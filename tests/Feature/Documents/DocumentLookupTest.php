<?php

use App\Documents\DocumentLookup;
use App\Documents\PadronImporter;
use App\Documents\Ruc;
use App\Models\Customer;
use App\Models\SunatTaxpayer;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
 * Consultas de DNI y RUC (docs/11 §3): el RUC sale del padrón de SUNAT cargado en la base (gratis); el
 * DNI de json.pe, con caché para no pagar dos veces el mismo número.
 */

const PADRON_CABECERA = 'RUC|NOMBRE O RAZÓN SOCIAL|ESTADO DEL CONTRIBUYENTE|CONDICIÓN DE DOMICILIO|UBIGEO|TIPO DE VÍA|NOMBRE DE VÍA|CÓDIGO DE ZONA|TIPO DE ZONA|NÚMERO|INTERIOR|LOTE|DEPARTAMENTO|MANZANA|KILÓMETRO|';

/** Escribe un padrón de prueba con la misma forma que el de SUNAT (ISO-8859-1, separado por "|"). */
function padronDePrueba(array $filas): string
{
    $path = tempnam(sys_get_temp_dir(), 'padron').'.txt';
    file_put_contents($path, mb_convert_encoding(implode("\n", [PADRON_CABECERA, ...$filas])."\n", 'Windows-1252', 'UTF-8'));

    return $path;
}

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
    Http::preventStrayRequests();

    app(PadronImporter::class)->import(padronDePrueba([
        '20123456786|BODEGA LA ÑUSTA S.A.C.|ACTIVO|HABIDO|150101|AV.|JAVIER PRADO|URB.|SANTA PATRICIA|123|4|-|-|-|-|',
        '20552103816|DISTRIBUIDORA EL ANDINO S.A.|BAJA DE OFICIO|NO HALLADO|150132|-|-|-|-|-|-|-|-|-|-|',
        '10452159428|GARCIA CHANCO CARLOS AUGUSTO|ACTIVO|HABIDO|-|-|-|-|-|-|-|-|-|-|-|',
        'línea dañada sin columnas',
    ]));
});

test('el dígito verificador separa un RUC real de uno mal escrito', function (string $ruc, bool $valido) {
    expect(Ruc::isValid($ruc))->toBe($valido);
})->with([
    ['20123456786', true], ['20552103816', true], ['10452159428', true],
    ['20123456789', false], ['30123456786', false], ['2012345678', false],
]);

test('el padrón se carga con tildes, ñ y domicilio legible, y descarta líneas dañadas', function () {
    $empresa = SunatTaxpayer::find('20123456786');

    expect(SunatTaxpayer::count())->toBe(3)
        ->and($empresa->name)->toBe('BODEGA LA ÑUSTA S.A.C.')
        ->and($empresa->address)->toBe('AV. JAVIER PRADO NRO. 123 INT. 4 URB. SANTA PATRICIA')
        ->and($empresa->ubigeo)->toBe('150101')
        ->and(SunatTaxpayer::find('10452159428')->address)->toBeNull()
        ->and(DB::table('sunat_padron_imports')->value('status'))->toBe('done');
});

test('la carga de cada noche solo reescribe lo que cambió', function () {
    $resultado = app(PadronImporter::class)->import(padronDePrueba([
        '20123456786|BODEGA LA ÑUSTA S.A.C.|ACTIVO|HABIDO|150101|AV.|JAVIER PRADO|URB.|SANTA PATRICIA|123|4|-|-|-|-|',
        '20552103816|DISTRIBUIDORA EL ANDINO S.A.|ACTIVO|HABIDO|150132|-|-|-|-|-|-|-|-|-|-|',
        '10452159428|GARCIA CHANCO CARLOS AUGUSTO|ACTIVO|HABIDO|-|-|-|-|-|-|-|-|-|-|-|',
        '20601234565|NUEVA EMPRESA E.I.R.L.|ACTIVO|HABIDO|-|-|-|-|-|-|-|-|-|-|-|',
    ]));

    expect($resultado)->toBe(['rows_read' => 4, 'rows_changed' => 2])
        ->and(SunatTaxpayer::find('20552103816')->status)->toBe('ACTIVO');
});

test('el comando también lee el ZIP oficial', function () {
    $zip = tempnam(sys_get_temp_dir(), 'padron').'.zip';
    $archivo = new ZipArchive;
    $archivo->open($zip, ZipArchive::CREATE);
    $archivo->addFile(padronDePrueba(['20601234565|NUEVA EMPRESA E.I.R.L.|ACTIVO|HABIDO|-|-|-|-|-|-|-|-|-|-|-|']), 'padron_reducido_ruc.txt');
    $archivo->close();

    $this->artisan('sunat:padron-import', ['--file' => $zip])->assertSuccessful();

    expect(SunatTaxpayer::find('20601234565')?->name)->toBe('NUEVA EMPRESA E.I.R.L.');
});

test('en caja, un RUC sale del padrón sin llamar a internet y avisa si está de baja', function () {
    $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => '20552103816'])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('name', 'DISTRIBUIDORA EL ANDINO S.A.')
        ->assertJsonPath('sunat.can_be_invoiced', false)
        ->assertJsonPath('sunat.warning', 'Este RUC figura en SUNAT como «BAJA DE OFICIO»: no se le debería emitir factura.');

    expect(Customer::where('dni', '20552103816')->value('document_type'))->toBe('ruc');
    Http::assertNothingSent();
});

test('en caja, un RUC mal escrito no gasta consulta', function () {
    $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => '20123456789'])
        ->assertJsonValidationErrors(['document' => 'Ese RUC no es válido: revisa los 11 dígitos.']);
});

test('en caja, el DNI se consulta en json.pe con su token y se registra al cliente', function () {
    config(['services.jsonpe.token' => 'tkn-prueba']);
    Http::fake(['api.json.pe/api/dni' => Http::response(['success' => true, 'message' => 'exito', 'data' => [
        'numero' => '27427864', 'nombres' => 'ROSA MARIA', 'apellido_paterno' => 'QUISPE', 'apellido_materno' => 'MAMANI',
        'nombre_completo' => 'QUISPE MAMANI, ROSA MARIA', 'codigo_verificacion' => '7',
    ]])]);

    $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => '27427864'])
        ->assertOk()->assertJsonPath('name', 'ROSA MARIA')->assertJsonPath('last_name', 'QUISPE MAMANI');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.json.pe/api/dni'
        && $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer tkn-prueba')
        && $request['dni'] === '27427864');
});

test('un mismo DNI se paga una sola vez: la respuesta queda en caché', function () {
    config(['services.jsonpe.token' => 'tkn-prueba']);
    Http::fake(['api.json.pe/api/dni' => Http::response(['success' => true, 'data' => [
        'nombres' => 'ROSA', 'apellido_paterno' => 'QUISPE', 'apellido_materno' => 'MAMANI',
    ]])]);
    $lookup = app(DocumentLookup::class);

    $lookup->person('27427864');
    $lookup->person('27427864');

    Http::assertSentCount(1);
});

test('json.pe sin el DNI responde "no encontrado"; sin token o caído, se pide registro manual', function () {
    config(['services.jsonpe.token' => 'tkn-prueba']);
    Http::fake([
        'api.json.pe/api/dni' => Http::sequence()
            ->push(['success' => false, 'message' => 'No se encontró DNI'], 404)
            ->push(['success' => false, 'message' => 'Sin créditos'], 402),
    ]);

    $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => '11111111'])
        ->assertJsonPath('success', false)->assertJsonPath('message', 'No se encontró el documento. Verifica el número o registra al cliente manualmente.');
    $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => '22222222'])
        ->assertJsonPath('success', false)->assertJsonPath('message', 'La consulta de DNI/RUC no está disponible. Registra al cliente manualmente.');

    config(['services.jsonpe.token' => null]);
    $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => '33333333'])
        ->assertJsonPath('message', 'La consulta de DNI/RUC no está configurada. Registra al cliente manualmente.');

    expect(Customer::whereIn('dni', ['11111111', '22222222', '33333333'])->exists())->toBeFalse();
});

test('la tienda online muestra la razón social del RUC solo desde el padrón', function () {
    $this->getJson('/api/storefront/ruc/20123456786')
        ->assertOk()
        ->assertJsonPath('name', 'BODEGA LA ÑUSTA S.A.C.')
        ->assertJsonPath('can_be_invoiced', true)
        ->assertJsonMissingPath('domicile_condition');

    $this->getJson('/api/storefront/ruc/20123456789')->assertNotFound()->assertJsonPath('found', false);
    $this->getJson('/api/storefront/ruc/20601234565')->assertNotFound();
    Http::assertNothingSent();
});

test('el checkout no acepta factura a un RUC de baja ni a uno inexistente', function () {
    $producto = makeProduct($this->branch, ['unit_price' => 5, 'stock' => 10]);
    $pedido = fn (string $ruc) => $this->postJson('/api/storefront/checkout', [
        'branch_id' => $this->branch->id,
        'items' => [['product_id' => $producto->id, 'quantity' => 1]],
        'voucher' => 'invoice',
        ...contacto(['dni' => $ruc]),
    ]);

    $pedido('20552103816')->assertUnprocessable()->assertJsonValidationErrors(['customer.dni' => 'BAJA DE OFICIO']);
    $pedido('20601234565')->assertUnprocessable()->assertJsonValidationErrors(['customer.dni' => 'No encontramos ese RUC']);
    $pedido('20123456786')->assertCreated();
});

test('sin padrón cargado la tienda no afirma que un RUC no existe ni bloquea la factura', function () {
    DB::table('sunat_padron_imports')->delete();
    SunatTaxpayer::query()->delete();
    Cache::forget('documents:padron-loaded');

    $this->getJson('/api/storefront/ruc/20123456786')->assertOk()->assertJsonPath('found', null);

    $producto = makeProduct($this->branch, ['unit_price' => 5, 'stock' => 10]);
    $this->postJson('/api/storefront/checkout', [
        'branch_id' => $this->branch->id,
        'items' => [['product_id' => $producto->id, 'quantity' => 1]],
        'voucher' => 'invoice',
        ...contacto(['dni' => '20123456786']),
    ])->assertCreated();
});
