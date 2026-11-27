<?php

use App\Models\Branch;
use App\Notifications\StorefrontSalePending;
use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * El menú lateral y la barra superior se arman con lo que comparte el servidor. Con Spatie 7,
 * getPermissionNames() devuelve solo los permisos directos: el menú quedaba vacío para todos los
 * roles (que reciben sus permisos a través del rol).
 */

beforeEach(fn () => $this->seed(SystemSeeder::class));

test('el menú recibe los permisos que vienen del rol, la sede y la marca', function () {
    $branch = makeBranch('Tienda Centro');
    $cajero = staffUser('cashier', ['branch_id' => $branch->id]);

    $this->actingAs($cajero)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.permissions', fn ($permissions) => collect($permissions)->contains('create sales')
                && collect($permissions)->doesntContain('view users'))
            ->where('auth.user.branch_name', $branch->name)
            ->has('tenant.branding.primary_color'));

    $this->actingAs(staffUser('root'))->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.permissions', fn ($permissions) => count($permissions) > 40));
});

test('la campana muestra los avisos sin leer; abrir uno lo marca y lleva a lo que avisa', function () {
    $admin = staffUser('administrator', ['branch_id' => makeBranch('Tienda')->id]);
    $sale = makeSale(Branch::first(), ['status' => 'pending_activation']);
    $admin->notify(new StorefrontSalePending($sale));

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('notifications.unread', 1)->has('notifications.latest', 1));

    $id = $admin->notifications()->first()->id;
    $this->actingAs($admin)->get(route('notifications.open', $id))->assertRedirect('/sales/history?status=pending_activation');
    expect($admin->fresh()->unreadNotifications()->count())->toBe(0);

    // Las de otro usuario no se abren.
    $other = staffUser('administrator', ['branch_id' => Branch::first()->id]);
    $this->actingAs($other)->get(route('notifications.open', $id))->assertNotFound();
});
