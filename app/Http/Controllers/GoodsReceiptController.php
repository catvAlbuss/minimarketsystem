<?php

namespace App\Http\Controllers;

use App\Actions\Purchases\ReceiveGoods;
use App\Catalog\ProductCodeResolver;
use App\Concerns\HasBranchScope;
use App\Models\InventoryStock;
use App\Models\ProductBarcode;
use App\Models\Products;
use App\Models\Provider;
use App\Support\Barcode;
use App\Support\Pricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Llegó mercadería» (docs/04 §14): escanear lo que llegó, cuántas (unidades o cajas) y cuánto se pagó.
 * Más corto que el pedido de Compras: la mercadería entra al stock en el acto y queda su costo.
 */
class GoodsReceiptController extends Controller
{
    use HasBranchScope;

    /** Productos distintos en un mismo ingreso. */
    public const MAX_ITEMS = 100;

    public function create(Request $request): Response
    {
        $branches = $this->availableBranches();

        return Inertia::render('buys/Receive', [
            'providers' => Provider::query()->orderBy('company_name')->get(['id', 'company_name']),
            'branches' => $branches,
            'branch_id' => $this->isGlobalUser() ? $branches->first()?->id : $this->currentBranchId(),
            // Cambiar el precio desde el aviso de costo: quien edita productos del catálogo.
            'canEditPrices' => $request->user()->can('edit products'),
        ]);
    }

    /** Un producto por código escaneado (unidad o caja) o por id elegido en el buscador. */
    public function product(Request $request, ProductCodeResolver $resolver): JsonResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'required_without:id', 'string', 'max:64'],
            'id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $presentationId = null;
        $productId = $data['id'] ?? null;
        if ($productId === null) {
            $match = $resolver->resolve(Barcode::normalize((string) $data['code']));
            $productId = $match['product_id'] ?? null;
            $presentationId = $match['presentation_id'] ?? null;
        }

        $product = $productId === null ? null : Products::query()->find($productId);
        if ($product === null) {
            return response()->json(['message' => 'Ese código todavía no está registrado. Regístralo en Productos y vuelve a escanearlo.'], 404);
        }

        $branchId = $this->operatingBranchId($data['branch_id'] ?? null);

        return response()->json(['data' => [
            'id' => $product->id,
            'code' => $product->code,
            'name' => $product->name,
            'price' => Pricing::finalUnitPrice($product),
            'cost_price' => round((float) $product->cost_price, 4),
            'stock' => (int) InventoryStock::query()->where('branch_id', $branchId)->where('product_id', $product->id)->value('quantity'),
            'unit_code' => $product->unit_code,
            'presentations' => $product->presentations()->get(['id', 'product_id', 'label', 'units_per_pack'])
                ->map(fn (ProductBarcode $presentation): array => [
                    'id' => $presentation->id,
                    'name' => $presentation->presentationName(),
                    'units' => (int) $presentation->units_per_pack,
                ])->values(),
            // Se escaneó el código de la caja: llega por cajas.
            'presentation_id' => $presentationId,
        ]]);
    }

    public function store(Request $request, ReceiveGoods $receiveGoods): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'id_provider' => ['nullable', 'integer', Rule::exists('providers', 'id')],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.id_products' => ['required', 'integer', 'distinct:strict', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'items.*.presentation_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            // Cuánto se pagó: por unidad, por caja o el total del lote. Vacío: el costo que ya tenía.
            'items.*.cost_mode' => ['nullable', 'in:unit,pack,total'],
            'items.*.cost' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], [
            'items.required' => 'Escanea o busca al menos un producto.',
            'items.*.id_products.distinct' => 'Un producto está dos veces: deja una sola fila y suma las cantidades.',
            'items.*.quantity.min' => 'La cantidad debe ser al menos 1.',
        ]);

        // Sucursal: la del usuario; un usuario global elige (ADR-010). Quién registra: el autenticado.
        $branchId = $this->operatingBranchId($data['branch_id'] ?? null);
        $result = $receiveGoods->handle($request->user()->id, $branchId, $data['id_provider'] ?? null, $data['items']);

        return response()->json([
            'message' => 'Listo: la mercadería ya está en el stock.',
            'data' => [
                'buy_id' => $result['buy']->id,
                'voucher_number' => $result['buy']->voucher_number,
                'total' => (float) $result['buy']->total,
                'alerts' => $result['alerts'],
            ],
        ], 201);
    }
}
