<?php

namespace App\Http\Controllers;

use App\Billing\Entitlements;
use App\Concerns\HasBranchScope;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    use HasBranchScope;

    /**
     * Lista las sucursales. Solo usuarios globales ven todas; los demás no tienen acceso.
     */
    public function index(): Response
    {
        abort_if(! $this->isGlobalUser(), 403, 'Solo los administradores globales pueden gestionar sucursales.');

        $branches = Branch::with('user:id,name,lastname')->get();

        return Inertia::render('branches/index', [
            'branches' => $branches,
            'users' => User::query()->staff()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Guarda una nueva sucursal. Solo usuarios globales.
     */
    public function store(Request $request)
    {
        abort_if(! $this->isGlobalUser(), 403, 'Solo los administradores globales pueden crear sucursales.');

        $validated = $request->validate([
            'id_users' => ['required', 'exists:users,id'],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string'],
            'opening_time' => ['required'],
            'closing_time' => ['required'],
            'state' => ['required', 'in:active,inactive'],
            // Ubicación para calcular la distancia de delivery (ambas o ninguna).
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ]);

        // Límite de sucursales del plan (Individual y Negocio: 1; Multisede: 5).
        if (! app(Entitlements::class)->allows('branches', Branch::count())) {
            return back()->withErrors(['name' => 'Tu plan no permite más sucursales. Cambia a un plan Multisede para agregar otra.']);
        }

        Branch::create($validated);

        return to_route('branches.index');
    }

    /**
     * Actualiza una sucursal existente. Solo usuarios globales.
     */
    public function update(Request $request, Branch $branch)
    {
        abort_if(! $this->isGlobalUser(), 403, 'Solo los administradores globales pueden editar sucursales.');

        $validated = $request->validate([
            'id_users' => 'required|exists:users,id',
            'name' => 'required|string|max:255',
            'address' => 'required|string',
            'opening_time' => 'required',
            'closing_time' => 'required',
            'state' => 'required|in:active,inactive',
            // Ubicación para calcular la distancia de delivery (ambas o ninguna).
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ]);

        $branch->update($validated);

        return redirect()->back()->with('message', 'Sucursal actualizada');
    }

    /**
     * Elimina una sucursal. Solo usuarios globales.
     */
    public function destroy(Branch $branch)
    {
        abort_if(! $this->isGlobalUser(), 403, 'Solo los administradores globales pueden eliminar sucursales.');

        $branch->delete();

        return redirect()->back()->with('message', 'Sucursal eliminada');
    }
}
