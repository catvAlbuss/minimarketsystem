<?php

use App\Models\Customer;
use App\Models\Products;
use App\Models\Tenant;
use App\Support\AlcoholRules;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\SystemSeeder;

/*
 * Venta de alcohol (docs/04 §12): horario de la ordenanza del distrito y ley seca, en la caja. Sin reglas
 * guardadas nada cambia; un producto que no es alcohol nunca se bloquea.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    config(['inertia.ssr.enabled' => false]);
    $this->branch = makeBranch('Tienda');
    $this->cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
    $this->cerveza = makeProduct($this->branch, ['name' => 'Cerveza Pilsen 355 ml', 'unit_price' => 4, 'stock' => 50]);
    $this->cerveza->update(['is_alcoholic' => true]);
    $this->pan = makeProduct($this->branch, ['code' => '7751271000024', 'name' => 'Pan', 'unit_price' => 0.5, 'stock' => 50]);
});

function venderAlcohol(object $test, $product)
{
    return $test->actingAs($test->cajero)->postJson(route('sales.store'), [
        'id_customers' => Customer::first()->id, 'payment_method' => 'cash', 'voucher' => 'ticket',
        'items' => [['id' => $product->id, 'quantity' => 1]],
    ]);
}

function horaDeLima(int $hour, int $minute = 0, string $date = '2026-12-10'): CarbonImmutable
{
    return CarbonImmutable::parse("{$date} {$hour}:{$minute}", AlcoholRules::TIMEZONE)->utc();
}

test('sin reglas guardadas se vende alcohol a cualquier hora, como antes', function () {
    $this->travelTo(horaDeLima(3));

    venderAlcohol($this, $this->cerveza)->assertOk();
});

test('horario del distrito: fuera de hora la caja no vende alcohol, pero sí lo demás', function () {
    app(TenantContext::class)->getOrFail()->update(['alcohol_rules' => ['hours_from' => '08:00', 'hours_to' => '23:00']]);

    $this->travelTo(horaDeLima(23, 15));
    venderAlcohol($this, $this->cerveza)->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'de 08:00 a 23:00'));
    venderAlcohol($this, $this->pan)->assertOk();

    $this->travelTo(horaDeLima(22, 59));
    venderAlcohol($this, $this->cerveza)->assertOk();
});

test('un horario que cruza la medianoche (10:00 a 02:00) permite la 01:00 y bloquea las 03:00', function () {
    $rules = AlcoholRules::of(new Tenant(['alcohol_rules' => ['hours_from' => '10:00', 'hours_to' => '02:00']]));

    expect($rules->blockedReason(horaDeLima(1)))->toBeNull()
        ->and($rules->blockedReason(horaDeLima(12)))->toBeNull()
        ->and($rules->blockedReason(horaDeLima(3)))->not->toBeNull();
});

test('ley seca: bloquea dentro de las fechas y deja de bloquear al terminar', function () {
    app(TenantContext::class)->getOrFail()->update(['alcohol_rules' => ['dry_laws' => [
        ['from' => '2026-12-12T08:00', 'to' => '2026-12-14T08:00', 'reason' => 'Elecciones'],
    ]]]);

    $this->travelTo(horaDeLima(20, 0, '2026-12-13'));
    venderAlcohol($this, $this->cerveza)->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'Ley seca (Elecciones)'));

    $this->travelTo(horaDeLima(8, 0, '2026-12-14'));
    venderAlcohol($this, $this->cerveza)->assertOk();
});

test('la administración general guarda el horario y la ley seca; las fechas pasadas se descartan', function () {
    $this->travelTo(horaDeLima(12));
    $admin = staffUser('administrator_general');

    $this->actingAs($admin)->put(route('alcohol.update'), [
        'hours_from' => '08:00', 'hours_to' => '23:00',
        'dry_laws' => [
            ['from' => '2026-12-01T08:00', 'to' => '2026-12-02T08:00', 'reason' => 'Pasada'],
            ['from' => '2027-04-10T08:00', 'to' => '2027-04-12T08:00', 'reason' => 'Elecciones'],
        ],
    ])->assertSessionHasNoErrors();

    $rules = AlcoholRules::of(app(TenantContext::class)->getOrFail()->fresh())->toArray();
    expect($rules['hours_from'])->toBe('08:00')
        ->and($rules['dry_laws'])->toHaveCount(1)
        ->and($rules['dry_laws'][0]['reason'])->toBe('Elecciones');

    $this->actingAs($admin)->get(route('alcohol.edit'))->assertOk();
});

test('el cajero no cambia las reglas de alcohol', function () {
    $this->actingAs($this->cajero)->put(route('alcohol.update'), ['hours_from' => null, 'hours_to' => null])->assertForbidden();
});

test('una ley seca que termina antes de empezar no se guarda', function () {
    $this->actingAs(staffUser('administrator_general'))->put(route('alcohol.update'), [
        'dry_laws' => [['from' => '2027-04-12T08:00', 'to' => '2027-04-10T08:00']],
    ])->assertSessionHasErrors('dry_laws.0.to');
});

test('la ficha del producto marca y desmarca la bebida alcohólica', function () {
    $admin = staffUser('administrator', ['branch_id' => $this->branch->id]);

    $this->actingAs($admin)->post(route('products.store'), [
        'code' => '7751271000031', 'name' => 'Ron Cartavio 750 ml', 'unit_price' => 30, 'higher_price' => 0,
        'stock' => 6, 'promotion_discount' => 0, 'state' => 'active', 'is_alcoholic' => true,
    ])->assertSessionHasNoErrors();

    expect(Products::query()->where('code', '7751271000031')->sole()->is_alcoholic)->toBeTrue()
        ->and($this->pan->fresh()->is_alcoholic)->toBeFalse();
});
