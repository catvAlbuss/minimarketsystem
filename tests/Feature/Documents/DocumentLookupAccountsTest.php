<?php

use App\Billing\Entitlements;
use App\Documents\DocumentLookup;
use App\Models\Customer;
use App\Models\DocumentLookupSetting;
use App\Tenancy\TenantContext;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Consultas DNI (docs/11 §3): el plan incluye un cupo mensual con la cuenta de Hyper en APIsPERU (el token
 * nunca sale del servidor). Una tienda puede conectar su propia cuenta y entonces no tiene tope del plan.
 * Cada tienda ve su propio consumo y el caché no se comparte entre tiendas.
 */

const RESPUESTA_APISPERU_DNI = ['success' => true, 'dni' => '27427864', 'nombres' => 'ROSA MARIA', 'apellidoPaterno' => 'QUISPE', 'apellidoMaterno' => 'MAMANI'];

/** Contrato del minimarket con N consultas DNI al mes (null = sin tope) y la cuenta de Hyper configurada. */
function planConDni(?int $cupo): void
{
    config(['services.apisperu.token' => 'token-de-hyper-0123456789abcdef']);
    $tenant = app(TenantContext::class)->getOrFail();
    $tenant->subscription()->update(['limits' => ['branches' => null, 'users' => null, 'dni_lookups' => $cupo]]);
    $tenant->unsetRelation('subscription');
}

const RESPUESTA_JSONPE_DNI = ['success' => true, 'message' => 'exito', 'data' => [
    'numero' => '27427864', 'nombres' => 'ROSA MARIA', 'apellido_paterno' => 'QUISPE', 'apellido_materno' => 'MAMANI',
]];

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->branch = makeBranch('Tienda');
    $this->cajero = staffUser('cashier', ['branch_id' => $this->branch->id]);
    $this->dueno = staffUser('root');
    // Sin SSR: Http::preventStrayRequests también bloquearía la llamada al servidor SSR de Vite.
    config(['inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();
});

test('con APIsPERU se consulta con el token de la tienda y se registra al cliente', function () {
    conectarConsultas('apisperu', 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.prueba');
    Http::fake(['dniruc.apisperu.com/api/v1/dni/*' => Http::response([
        'success' => true, 'dni' => '27427864', 'nombres' => 'ROSA MARIA', 'apellidoPaterno' => 'QUISPE', 'apellidoMaterno' => 'MAMANI',
    ])]);

    $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => '27427864'])
        ->assertJsonPath('name', 'ROSA MARIA')->assertJsonPath('last_name', 'QUISPE MAMANI');

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://dniruc.apisperu.com/api/v1/dni/27427864')
        && $request['token'] === 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.prueba');
});

test('APIsPERU sin resultado es "no encontrado", no un error', function () {
    conectarConsultas('apisperu', 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.prueba');
    Http::fake(['dniruc.apisperu.com/*' => Http::response(['success' => false, 'message' => 'No se encontraron resultados.'])]);

    $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => '11111111'])
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'No se encontró el documento. Verifica el número o registra al cliente manualmente.');
});

test('una tienda sin cuenta conectada no usa la de otra ni el caché de otra', function () {
    conectarConsultas();
    Http::fake(['api.json.pe/api/dni' => Http::response(RESPUESTA_JSONPE_DNI)]);
    app(DocumentLookup::class)->person('27427864');

    $otra = $this->createTenant('otra');
    $cajeroB = app(TenantContext::class)->run($otra, function () {
        $this->seed(SystemSeeder::class);

        return staffUser('cashier', ['branch_id' => makeBranch('B')->id]);
    });

    $this->actingAs($cajeroB)->postJson('http://otra.hyper.localhost/customers/lookup', ['document' => '27427864'])
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Tu plan no incluye consultas DNI (Ajustes → Consultas DNI). Registra al cliente manualmente.');

    Http::assertSentCount(1);
});

test('el consumo del mes se cuenta por tienda: las consultas pagadas y las que salieron del caché', function () {
    conectarConsultas();
    Http::fake(['api.json.pe/api/dni' => Http::response(RESPUESTA_JSONPE_DNI)]);
    $lookup = app(DocumentLookup::class);

    $lookup->person('27427864');
    $lookup->person('27427864');
    $lookup->person('27427864');

    $uso = DB::table('document_lookup_usage')->sole();
    expect($uso->provider)->toBe('jsonpe')
        ->and($uso->queries)->toBe(1)
        ->and($uso->cache_hits)->toBe(2)
        ->and($uso->period)->toBe(now('America/Lima')->format('Y-m'));
});

test('el dueño conecta su cuenta: el token se prueba, se guarda cifrado y nunca vuelve al navegador', function () {
    $token = 'tkn-real-0123456789abcdefXYZ';
    Http::fake(['api.json.pe/api/ruc' => Http::response(['success' => true, 'data' => [
        'ruc' => '20131312955', 'nombre_o_razon_social' => 'SUNAT', 'estado' => 'ACTIVO', 'condicion' => 'HABIDO',
    ]])]);

    $this->actingAs($this->dueno)->put(route('document-lookup.update'), ['provider' => 'jsonpe', 'token' => $token, 'enabled' => true])
        ->assertSessionHasNoErrors();

    $guardado = DocumentLookupSetting::sole();
    expect($guardado->token)->toBe($token)
        ->and(DB::table('document_lookup_settings')->value('token'))->not->toContain($token);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', "Bearer {$token}") && $request['ruc'] === '20131312955');

    $this->actingAs($this->dueno)->get(route('document-lookup.edit'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/DocumentLookup')
            ->where('settings.provider', 'jsonpe')
            ->where('settings.token_hint', 'tkn-••••fXYZ')
            ->where('usage.own_queries', 0));
    expect($this->actingAs($this->dueno)->get(route('document-lookup.edit'))->getContent())->not->toContain($token);
});

test('un token que no responde no se guarda', function () {
    Http::fake(['api.json.pe/*' => Http::response(['success' => false, 'message' => 'No se encontró RUC'], 404)]);

    $this->actingAs($this->dueno)->put(route('document-lookup.update'), ['provider' => 'jsonpe', 'token' => 'tkn-vencido-0123456789abcd', 'enabled' => true])
        ->assertSessionHasErrors(['token' => 'Probamos el token y no respondió. Revisa que esté completo, vigente y con consultas disponibles.']);

    expect(DocumentLookupSetting::count())->toBe(0);
});

test('la caja no puede ver ni cambiar la cuenta de consultas', function () {
    $this->actingAs($this->cajero)->get(route('document-lookup.edit'))->assertForbidden();
    $this->actingAs($this->cajero)->put(route('document-lookup.update'), ['provider' => 'jsonpe', 'token' => 'tkn-0123456789abcdefghij', 'enabled' => true])
        ->assertForbidden();

    expect(DocumentLookupSetting::count())->toBe(0);
});

test('el plan incluye consultas con la cuenta de Hyper: la tienda no ve ni necesita un token', function () {
    planConDni(300);
    Http::fake(['dniruc.apisperu.com/api/v1/dni/*' => Http::response(RESPUESTA_APISPERU_DNI)]);

    $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => '27427864'])
        ->assertJsonPath('success', true)->assertJsonPath('name', 'ROSA MARIA');

    Http::assertSent(fn ($request) => $request['token'] === 'token-de-hyper-0123456789abcdef');
    expect(DB::table('document_lookup_usage')->value('provider'))->toBe('hyper');

    $this->actingAs($this->dueno)->get(route('document-lookup.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('included.quota', 300)->where('included.used', 1)->where('included.in_use', true));
    expect($this->actingAs($this->dueno)->get(route('document-lookup.edit'))->getContent())->not->toContain('token-de-hyper');
});

test('al agotar el cupo del plan se avisa y la caja sigue; lo que sale del caché no descuenta', function () {
    planConDni(2);
    Http::fake(['dniruc.apisperu.com/api/v1/dni/*' => Http::response(RESPUESTA_APISPERU_DNI)]);

    foreach (['27427864', '27427864', '27427864', '41234567'] as $dni) {
        $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => $dni])->assertJsonPath('success', true);
        Customer::query()->where('dni', $dni)->forceDelete();
    }

    $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => '45678912'])
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', fn (string $message) => str_starts_with($message, 'Ya usaste las 2 consultas DNI de tu plan este mes'));

    Http::assertSentCount(2);
});

test('con su propia cuenta conectada, la tienda no usa el cupo de Hyper', function () {
    planConDni(1);
    conectarConsultas();
    Http::fake(['api.json.pe/api/dni' => Http::response(RESPUESTA_JSONPE_DNI)]);

    $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => '27427864'])->assertJsonPath('success', true);

    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer tkn-prueba-0123456789abcdef'));
    expect(DB::table('document_lookup_usage')->where('provider', 'hyper')->exists())->toBeFalse();
});

test('un contrato antiguo sin la clave no incluye consultas (nunca "sin tope")', function () {
    config(['services.apisperu.token' => 'token-de-hyper-0123456789abcdef']);

    expect(app(TenantContext::class)->getOrFail()->subscription->limits)->not->toHaveKey('dni_lookups')
        ->and(app(Entitlements::class)->monthlyQuota('dni_lookups'))->toBe(0);

    $this->actingAs($this->cajero)->postJson(route('customers.lookup'), ['document' => '27427864'])
        ->assertJsonPath('message', 'Tu plan no incluye consultas DNI (Ajustes → Consultas DNI). Registra al cliente manualmente.');
});
