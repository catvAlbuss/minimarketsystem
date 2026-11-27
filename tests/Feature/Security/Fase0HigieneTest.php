<?php

use App\Models\Branch;
use App\Models\Buy;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\User;
use App\Notifications\StorefrontSalePending;
use Database\Seeders\DemoSeeder;
use Database\Seeders\SystemSeeder;
use Database\Seeders\SystemUserSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * Regresiones del bloque 1 de la Fase 0 (docs/12-fase-0-seguridad.md).
 */

function staffUser(string $role, array $attributes = []): User
{
    $user = User::factory()->create(['role' => $role, ...$attributes]);
    $user->assignRole($role);

    return $user;
}

function salePayload(Customer $customer, User $seller, array $attributes = []): array
{
    return [
        'id_customers' => $customer->id,
        'id_users' => $seller->id,
        'voucher_number' => 'T-'.uniqid(),
        'igv' => 0.18,
        'total' => 10,
        'payment_method' => 'cash',
        'voucher' => 'ticket',
        ...$attributes,
    ];
}

beforeEach(function () {
    $this->seed(SystemSeeder::class);
});

test('S-C1: el seeder de sistema no crea cuentas con contraseña conocida', function () {
    $conPasswordConocida = User::all()->filter(fn (User $user) => Hash::check('password', $user->password));

    expect($conPasswordConocida)->toBeEmpty();
});

test('S-C1: el usuario técnico del storefront no puede iniciar sesión ni tiene roles', function () {
    $system = User::where('email', SystemUserSeeder::EMAIL)->sole();

    expect($system->state)->toBe('inactive')
        ->and($system->getRoleNames())->toBeEmpty()
        ->and($system->branch_id)->toBe(Branch::where('name', 'Sucursal General')->value('id'));
});

test('S-C1: las cuentas demo solo se crean en local o testing', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => app(DemoSeeder::class)->run())->toThrow(RuntimeException::class);
});

test('S-C1: una migración ya no crea usuarios en una instalación nueva', function () {
    // RefreshDatabase migró desde cero: el único usuario técnico es el del seeder (contraseña aleatoria).
    expect(User::count())->toBe(1);
});

test('S-H9: un usuario inactivo no puede iniciar sesión y recibe el error genérico', function () {
    $user = staffUser('cashier', ['state' => 'inactive']);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('S-H9: un usuario activo sí inicia sesión', function () {
    $user = staffUser('cashier');

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});

test('S-H4: editar un usuario no escribe la contraseña en el log', function () {
    $admin = staffUser('root');
    $target = staffUser('cashier');
    Log::spy();

    $this->actingAs($admin)->put(route('users.update', $target), [
        ...$target->only(['name', 'lastname', 'dni', 'phone', 'address', 'email', 'affiliate', 'insured', 'work_modality', 'retention', 'entry_to_payroll', 'role', 'state']),
        'children' => 0,
        'entry_date' => now()->toDateString(),
        'password' => 'NuevaClave-Secreta-123',
        'password_confirmation' => 'NuevaClave-Secreta-123',
    ])->assertRedirect();

    Log::shouldNotHaveReceived('info');
    expect(Hash::check('NuevaClave-Secreta-123', $target->fresh()->password))->toBeTrue();
});

test('S-M7: el dashboard del cajero carga (antes consultaba una columna inexistente)', function () {
    $branch = Branch::first();
    $cashier = staffUser('cashier', ['branch_id' => $branch->id]);

    $this->actingAs($cashier)->get(route('dashboard'))->assertOk();
});

test('S-M12: existe la tabla notifications y la notificación de venta pendiente se guarda', function () {
    expect(Schema::hasTable('notifications'))->toBeTrue();

    $admin = staffUser('administrator');
    $sale = Sale::create(salePayload(Customer::first(), User::where('email', SystemUserSeeder::EMAIL)->sole()));

    $admin->notify(new StorefrontSalePending($sale));

    expect($admin->notifications()->count())->toBe(1);
});

test('A1: enviar y entregar un pedido guarda sus fechas', function () {
    $admin = staffUser('root');
    $sale = Sale::create(salePayload(Customer::first(), $admin, ['status' => 'processing', 'delivery_type' => 'delivery']));

    $this->actingAs($admin)->post(route('sales.ship', $sale))->assertRedirect();
    $this->actingAs($admin)->post(route('sales.deliver', $sale))->assertRedirect();

    $sale->refresh();
    expect($sale->status)->toBe('delivered')
        ->and($sale->shipped_at)->not->toBeNull()
        ->and($sale->delivered_at)->not->toBeNull();
});

test('S-L7: la ubicación del cliente se guarda en la venta', function () {
    $sale = Sale::create(salePayload(Customer::first(), User::first(), [
        'customer_lat' => -12.0464,
        'customer_lng' => -77.0428,
        'customer_address' => 'Av. Siempre Viva 123',
    ]));

    expect($sale->fresh()->customer_address)->toBe('Av. Siempre Viva 123');
});

test('Buy usa payment_status', function () {
    expect(Schema::hasColumn('buys', 'payment_status'))->toBeTrue()
        ->and(Schema::hasColumn('buys', 'state'))->toBeFalse()
        ->and(Buy::where('payment_status', 'pending')->count())->toBe(0);
});

test('S-H9: si desactivan a un usuario conectado, su sesión se cierra en la siguiente petición', function () {
    $user = staffUser('cashier', ['branch_id' => Branch::first()->id]);
    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->update(['state' => 'inactive']);

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});
