<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Models\CashSession;
use App\Models\Expense;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Apertura y cierre de caja con arqueo (Fase 4).
 */
class CashSessionController extends Controller
{
    use HasBranchScope;

    public const HISTORY = 20;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $current = CashSession::query()->open()->where('user_id', $user->id)->with('branch:id,name')->first();
        $totals = $current?->totalsByPaymentMethod();
        $expenses = $current?->expenses()->latest('id')->get(['id', 'category', 'amount', 'description', 'spent_at']);

        return Inertia::render('cash/Index', [
            'current' => $current === null ? null : [
                'id' => $current->id,
                'branch' => $current->branch?->name,
                'opened_at' => $current->opened_at,
                'opening_amount' => (float) $current->opening_amount,
                'totals' => $totals,
                'sales_count' => $current->salesCount(),
                'expenses' => $expenses,
                'expenses_total' => round((float) $expenses->sum('amount'), 2),
                'expected_cash' => $current->expectedCash($totals, round((float) $expenses->sum('amount'), 2)),
            ],
            'expenseCategories' => Expense::CATEGORIES,
            // Turnos recientes de la sucursal (o de todas, para un usuario global).
            'history' => CashSession::query()
                ->with(['user:id,name,lastname', 'branch:id,name'])
                ->when(! $this->isGlobalUser(), fn ($q) => $q->where('branch_id', $this->currentBranchId()))
                ->latest('id')
                ->limit(self::HISTORY)
                ->get(['id', 'branch_id', 'user_id', 'opening_amount', 'opened_at', 'closed_at', 'expected_cash', 'counted_cash', 'difference']),
            'branches' => $this->availableBranches(),
            'paymentMethods' => CashSession::PAYMENT_METHODS,
            'canCloseOthers' => $user->can('edit sales'),
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'opening_amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $branchId = $this->operatingBranchId($data['branch_id'] ?? null);

        // En su propia transacción (savepoint): en PostgreSQL el choque con el índice único "un turno
        // abierto por cajero" invalidaría la transacción que la rodea.
        try {
            DB::transaction(fn () => CashSession::query()->create([
                'branch_id' => $branchId,
                'user_id' => $request->user()->id,
                'opening_amount' => $data['opening_amount'],
                'opened_at' => now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['opening_amount' => 'Ya tienes una caja abierta: ciérrala antes de abrir otra.']);
        }

        return back()->with('success', 'Caja abierta. Tus ventas en caja quedan en este turno.');
    }

    public function close(Request $request, CashSession $session): RedirectResponse
    {
        $this->authorize('close', $session);
        $data = $request->validate([
            'counted_cash' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $closed = DB::transaction(function () use ($session, $data, $request): CashSession {
            $locked = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw new ConflictHttpException('Esta caja ya fue cerrada.');
            }

            $totals = $locked->totalsByPaymentMethod();
            $expensesTotal = $locked->expensesTotal();
            $expected = $locked->expectedCash($totals, $expensesTotal);
            $totals['expenses'] = ['count' => $locked->expenses()->count(), 'total' => $expensesTotal];
            $locked->forceFill([
                'closed_by' => $request->user()->id,
                'closed_at' => now(),
                'totals' => $totals,
                'expected_cash' => $expected,
                'counted_cash' => $data['counted_cash'],
                'difference' => round((float) $data['counted_cash'] - $expected, 2),
                'notes' => $data['notes'] ?? null,
            ])->save();

            return $locked;
        });

        $difference = (float) $closed->difference;
        $message = match (true) {
            $difference === 0.0 => 'Caja cerrada: el efectivo cuadra.',
            $difference > 0 => 'Caja cerrada con un sobrante de S/ '.number_format($difference, 2).'.',
            default => 'Caja cerrada con un faltante de S/ '.number_format(abs($difference), 2).'.',
        };

        return back()->with('success', $message);
    }
}
