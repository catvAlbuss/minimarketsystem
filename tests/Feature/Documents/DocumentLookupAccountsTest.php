<?php

use App\Documents\DocumentLookup;
use App\Models\DocumentLookupSetting;
use App\Tenancy\TenantContext;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Cada minimarket usa SU cuenta de consultas de DNI (json.pe o apisperu): los términos de ambos prohíben
 * compartir un token entre clientes. Cada tienda paga y ve su propio consumo (docs/11 §3).
 */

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
        ->assertJsonPath('message', 'La consulta de DNI no está conectada (Ajustes → Consultas DNI). Registra al cliente manualmente.');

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
            ->where('usage.queries', 0));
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
