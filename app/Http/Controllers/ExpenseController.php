<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Models\CashSession;
use App\Models\Expense;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gastos externos. El cajero registra lo que paga desde su caja abierta (se descuenta del arqueo); la
 * administración registra gastos aparte de la caja, en su sucursal (o la que elija, si es global).
 */
class ExpenseController extends Controller
{
    use HasBranchScope;

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(Expense::CATEGORIES))],
            'amount' => ['required', 'numeric', 'min:0.1', 'max:100000'],
            'description' => ['required', 'string', 'max:255'],
            'from_cash' => ['required', 'boolean'],
            'branch_id' => ['nullable', 'integer'],
        ], [
            'description.required' => 'Escribe en qué se gastó (p. ej. "Almuerzo de Rosa").',
        ]);
        $user = $request->user();

        if ($data['from_cash']) {
            $session = CashSession::query()->open()->where('user_id', $user->id)->first();
            if ($session === null) {
                throw ValidationException::withMessages(['from_cash' => 'Abre tu caja para registrar un gasto pagado con su efectivo.']);
            }
            if ((float) $data['amount'] > $session->expectedCash()) {
                throw ValidationException::withMessages(['amount' => 'El gasto es mayor que el efectivo que debería haber en tu caja.']);
            }
            $branchId = $session->branch_id;
        } else {
            abort_unless($user->can('edit sales'), 403, 'Solo la administración registra gastos fuera de la caja.');
            $branchId = $this->operatingBranchId($data['branch_id'] ?? null);
        }

        Expense::query()->create([
            'branch_id' => $branchId,
            'cash_session_id' => $data['from_cash'] ? $session->id : null,
            'user_id' => $user->id,
            'category' => $data['category'],
            'amount' => $data['amount'],
            'description' => $data['description'],
            'spent_at' => now(),
        ]);

        return back()->with('success', 'Gasto registrado.');
    }
}
