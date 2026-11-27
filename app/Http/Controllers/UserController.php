<?php

namespace App\Http\Controllers;

use App\Billing\Entitlements;
use App\Concerns\HasBranchScope;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\SystemUserSeeder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    use HasBranchScope;

    public function index(): Response
    {
        $users = User::query()->staff()
            ->select(['id', 'branch_id', 'name', 'lastname', 'dni', 'phone', 'address', 'email', 'children', 'affiliate', 'insured', 'work_modality', 'entry_date', 'retention', 'entry_to_payroll', 'role', 'state'])
            ->with('branch:id,name')
            ->orderBy('name')
            ->when(! $this->isGlobalUser(), function ($query) {
                $query->where('branch_id', $this->currentBranchId());
            })
            ->get();

        return Inertia::render('users/index', [
            'users' => $users,
            'branches' => $this->availableBranches(),
        ]);
    }

    public function store(Request $request)
    {
        $validate = $request->validate([
            'name' => ['required', 'string', 'max:250'],
            'lastname' => ['required', 'string', 'max:250'],
            'dni' => ['required', 'integer', 'digits:8'],
            'phone' => ['required', 'integer', 'digits:9'],
            'address' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'unique:users,email'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'children' => ['required', 'integer'],
            'affiliate' => ['required', 'in:ONP,AFP'],
            'insured' => ['required', 'in:EsSalud,SIS'],
            'work_modality' => ['required', 'in:fullTime,partTime'],
            'entry_date' => ['required'],
            'retention' => ['required', 'in:yes,no'],
            'entry_to_payroll' => ['required', 'in:yes,no'],
            // Solo roles que quien edita puede asignar: nadie concede más privilegio que el suyo.
            'role' => ['required', Rule::in($request->user()->assignableRoles())],
            'state' => ['required', 'in:active,inactive'],
            'branch_id' => ['nullable', 'exists:branches,id'],
        ]);

        // Non-global users can only create users for their branch
        $branchId = $this->isGlobalUser()
            ? ($validate['branch_id'] ?? null)
            : $this->currentBranchId();

        // Límite de personal del plan (no cuenta al usuario técnico de la tienda online ni a clientes).
        $staffCount = User::query()->where('email', '!=', SystemUserSeeder::EMAIL)->where('role', '!=', 'cliente')->count();
        if (! app(Entitlements::class)->allows('users', $staffCount)) {
            return back()->withErrors(['email' => 'Tu plan no permite más usuarios del personal. Cambia de plan para agregar otro.']);
        }

        $user = User::create([
            'branch_id' => $branchId,
            'name' => $validate['name'],
            'lastname' => $validate['lastname'],
            'dni' => $validate['dni'],
            'phone' => $validate['phone'],
            'address' => $validate['address'],
            'children' => $validate['children'],
            'email' => $validate['email'],
            'password' => $validate['password'],
            'affiliate' => $validate['affiliate'],
            'insured' => $validate['insured'],
            'work_modality' => $validate['work_modality'],
            'entry_date' => $validate['entry_date'],
            'retention' => $validate['retention'],
            'entry_to_payroll' => $validate['entry_to_payroll'],
            'role' => $validate['role'],
            'state' => $validate['state'],
        ]);

        // La columna `role` es informativa; los permisos vienen de Spatie (S-H9).
        $user->syncRoles([$validate['role']]);

        // Cuenta creada por un administrador, que responde por el correo: entra ya verificada.
        $user->forceFill(['email_verified_at' => now()])->save();

        return to_route('users.index');
    }

    public function update(Request $request, string $userId)
    {
        $user = User::query()->findOrFail($userId);

        // Su sucursal, y nunca un usuario de mayor jerarquía (p. ej. un admin general no edita a root).
        abort_unless($request->user()->canManageUser($user), 403, 'No tienes acceso a este usuario.');

        $validate = $request->validate([
            'name' => ['required', 'string', 'max:250'],
            'lastname' => ['required', 'string', 'max:250'],
            'dni' => ['required', 'integer'],
            'phone' => ['required', 'integer'],
            'address' => ['required', 'string'],
            'email' => ['required', 'string', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', Password::defaults(), 'confirmed'],
            'children' => ['required', 'integer'],
            'affiliate' => ['required', 'in:ONP,AFP'],
            'insured' => ['required', 'in:EsSalud,SIS'],
            'work_modality' => ['required', 'in:fullTime,partTime'],
            'entry_date' => ['required'],
            'retention' => ['required', 'in:yes,no'],
            'entry_to_payroll' => ['required', 'in:yes,no'],
            // Solo roles que quien edita puede asignar: nadie concede más privilegio que el suyo.
            'role' => ['required', Rule::in($request->user()->assignableRoles())],
            'state' => ['required', 'in:active,inactive'],
            'branch_id' => ['nullable', 'exists:branches,id'],
        ]);

        $payload = [
            'name' => $validate['name'],
            'lastname' => $validate['lastname'],
            'dni' => $validate['dni'],
            'phone' => $validate['phone'],
            'address' => $validate['address'],
            'email' => $validate['email'],
            'children' => $validate['children'],
            'affiliate' => $validate['affiliate'],
            'insured' => $validate['insured'],
            'work_modality' => $validate['work_modality'],
            'entry_date' => $validate['entry_date'],
            'retention' => $validate['retention'],
            'entry_to_payroll' => $validate['entry_to_payroll'],
            'role' => $validate['role'],
            'state' => $validate['state'],
        ];

        // Handle branch assignment
        if ($this->isGlobalUser()) {
            $payload['branch_id'] = $validate['branch_id'] ?? null;
        }

        if (! empty($validate['password'])) {
            $payload['password'] = $validate['password'];
        }

        $user->update($payload);
        $user->syncRoles([$validate['role']]);

        return to_route('users.index');
    }

    public function destroy(Request $request, string $userId)
    {
        $user = User::query()->findOrFail($userId);

        if ($request->user()?->id === $user->id) {
            return back()->withErrors([
                'delete' => 'No puedes eliminar tu propio usuario.',
            ]);
        }

        abort_unless($request->user()->canManageUser($user), 403, 'No tienes acceso a este usuario.');

        $user->delete();

        return to_route('users.index');
    }
}
