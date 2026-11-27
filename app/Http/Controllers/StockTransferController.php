<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\SendStockTransfer;
use App\Actions\Inventory\SettleStockTransfer;
use App\Billing\Entitlements;
use App\Concerns\HasBranchScope;
use App\Models\Branch;
use App\Models\StockTransfer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Transferencias de mercadería entre sucursales (ADR-010). Solo en planes con sedes.
 */
class StockTransferController extends Controller
{
    use HasBranchScope;

    public const PER_PAGE = 30;

    public function __construct(private readonly Entitlements $entitlements) {}

    public function index(): Response
    {
        $this->ensurePlanAllowsTransfers();
        $branchId = $this->currentBranchId();

        $transfers = StockTransfer::query()
            ->with(['fromBranch:id,name', 'toBranch:id,name', 'sender:id,name,lastname', 'items:id,stock_transfer_id,product_id,quantity', 'items.product:id,code,name'])
            // El personal de una sucursal ve las que salen o llegan a la suya.
            ->when(! $this->isGlobalUser(), fn ($q) => $q->where(fn ($q) => $q->where('from_branch_id', $branchId)->orWhere('to_branch_id', $branchId)))
            ->latest('id')
            ->simplePaginate(self::PER_PAGE);

        return Inertia::render('inventory/Transfers', [
            'transfers' => $transfers,
            'branches' => Branch::query()->where('state', 'active')->orderBy('name')->get(['id', 'name']),
            'userBranchId' => $branchId,
            'isGlobal' => $this->isGlobalUser(),
            'statuses' => StockTransfer::LABELS,
        ]);
    }

    public function store(Request $request, SendStockTransfer $send): RedirectResponse
    {
        $this->ensurePlanAllowsTransfers();

        $data = $request->validate([
            'from_branch_id' => ['nullable', 'integer'],
            'to_branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('state', 'active')],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ], [
            'items.required' => 'Agrega al menos un producto.',
            'items.*.product_id.distinct' => 'Un producto aparece dos veces: suma las cantidades en una sola línea.',
        ]);

        // El origen es la sucursal del usuario; un usuario global elige desde cuál envía.
        $fromBranchId = $this->operatingBranchId($data['from_branch_id'] ?? null, 'from_branch_id');

        $transfer = $send->handle(
            $request->user(),
            $fromBranchId,
            (int) $data['to_branch_id'],
            collect($data['items'])->mapWithKeys(fn (array $item) => [(int) $item['product_id'] => (int) $item['quantity']])->all(),
            $data['notes'] ?? null,
        );

        return back()->with('success', "Transferencia {$transfer->code} enviada: la mercadería ya salió de tu stock.");
    }

    /** Sin exigir el plan: si el minimarket bajó de plan, lo que estaba en tránsito igual se recibe o anula. */
    public function receive(Request $request, StockTransfer $transfer, SettleStockTransfer $settle): RedirectResponse
    {
        $this->authorize('receive', $transfer);

        $settle->receive($transfer, $request->user());

        return back()->with('success', "Transferencia {$transfer->code} recibida: la mercadería ya está en tu stock.");
    }

    public function cancel(Request $request, StockTransfer $transfer, SettleStockTransfer $settle): RedirectResponse
    {
        $this->authorize('cancel', $transfer);

        $settle->cancel($transfer, $request->user());

        return back()->with('success', "Transferencia {$transfer->code} anulada: la mercadería volvió al origen.");
    }

    private function ensurePlanAllowsTransfers(): void
    {
        abort_unless($this->entitlements->hasFeature('transfers'), 403, 'Tu plan no incluye transferencias entre sucursales. Cámbiate al plan Multisede.');
    }
}
