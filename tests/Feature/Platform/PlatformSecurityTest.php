<?php

use App\Models\Branch;
use App\Models\Category;
use App\Models\PlatformAuditLog;
use App\Models\PlatformUser;
use Database\Seeders\SystemSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;

/*
 * Seguridad del panel de plataforma: 2FA de administradores y "entrar como" auditado y en solo lectura.
 */

const PANEL = 'http://admin.hyper.localhost';
const LOCAL = 'http://localhost';

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->admin = PlatformUser::create(['name' => 'Soporte Hyper', 'email' => 'soporte@hyper.pe', 'password' => 'Clave-Plataforma-1']);
});

function enableTwoFactor(PlatformUser $admin): string
{
    $secret = app(Google2FA::class)->generateSecretKey(32);
    $admin->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

    return $secret;
}

// ── 2FA ──────────────────────────────────────────────────────────────────────

test('con 2FA, la contraseña sola no inicia sesión; el código correcto sí, y no se puede reutilizar', function () {
    $secret = enableTwoFactor($this->admin);
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    $this->post(PANEL.'/login', ['email' => 'soporte@hyper.pe', 'password' => 'Clave-Plataforma-1'])->assertRedirect(PANEL.'/two-factor');
    $this->assertGuest('platform');

    $this->post(PANEL.'/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post(PANEL.'/two-factor', ['code' => $code])->assertRedirect(PANEL);
    $this->assertAuthenticatedAs($this->admin, 'platform');

    // Mismo código otra vez (p. ej. interceptado): rechazado.
    $this->post(PANEL.'/logout');
    $this->post(PANEL.'/login', ['email' => 'soporte@hyper.pe', 'password' => 'Clave-Plataforma-1']);
    $this->post(PANEL.'/two-factor', ['code' => $code])->assertSessionHasErrors('code');
});

test('sin pasar por la contraseña no se puede enviar un código', function () {
    enableTwoFactor($this->admin);

    $this->post(PANEL.'/two-factor', ['code' => '123456'])->assertForbidden();
});

test('con 2FA obligatorio, un administrador sin activarlo solo puede activarlo', function () {
    config(['tenancy.platform_require_2fa' => true]);

    $this->actingAs($this->admin, 'platform')->get(PANEL.'/')->assertRedirect(PANEL.'/security');
    $this->actingAs($this->admin, 'platform')->get(PANEL.'/security')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('platform/Security')->where('enabled', false)->whereNot('qrSvg', null));
});

test('activar el 2FA exige confirmar con un código del secreto mostrado', function () {
    $this->actingAs($this->admin, 'platform')->get(PANEL.'/security');
    $secret = session('platform.2fa.setup_secret');

    $this->actingAs($this->admin, 'platform')->post(PANEL.'/security/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
    expect($this->admin->fresh()->hasTwoFactor())->toBeFalse();

    $this->actingAs($this->admin, 'platform')->post(PANEL.'/security/two-factor', ['code' => app(Google2FA::class)->getCurrentOtp($secret)]);
    expect($this->admin->fresh()->hasTwoFactor())->toBeTrue()
        ->and($this->admin->fresh()->getAttributes()['two_factor_secret'])->not->toBe($secret); // cifrado en la base
});

// ── "Entrar como" ────────────────────────────────────────────────────────────

test('entrar como el dueño: token de un solo uso, auditado, sesión de soporte en solo lectura', function () {
    $dueño = staffUser('root');
    $response = $this->actingAs($this->admin, 'platform')->post(PANEL."/tenants/{$this->tenant->id}/impersonate");
    $url = $response->headers->get('X-Inertia-Location') ?? $response->headers->get('Location');
    expect($url)->toStartWith('http://test.hyper.localhost/impersonate/');

    expect(PlatformAuditLog::where('action', 'impersonate.start')->sole())
        ->platform_user_id->toBe($this->admin->id)
        ->tenant_id->toBe($this->tenant->id)
        ->target_user_id->toBe($dueño->id);

    app('auth')->forgetGuards();
    $this->get($url)->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($dueño);

    // Ver sí; modificar no.
    $this->get(LOCAL.'/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->where('impersonatedBy', 'Soporte Hyper'));
    $this->post(LOCAL.'/categories', ['id_branches' => Branch::first()->id, 'name' => 'Soporte', 'description' => 'x'])
        ->assertSessionHasErrors('impersonation');
    expect(Category::where('name', 'Soporte')->exists())->toBeFalse();

    // El token ya se usó.
    app('auth')->forgetGuards();
    $this->get($url)->assertForbidden();
});

test('un token de soporte de otra tienda o vencido no sirve', function () {
    staffUser('root');
    $response = $this->actingAs($this->admin, 'platform')->post(PANEL."/tenants/{$this->tenant->id}/impersonate");
    $token = str($response->headers->get('X-Inertia-Location') ?? $response->headers->get('Location'))->afterLast('/');

    $otra = $this->createTenant('otra');
    app('auth')->forgetGuards();
    $this->get("http://otra.hyper.localhost/impersonate/{$token}")->assertForbidden();

    // Un token nuevo, usado después de su minuto de vigencia.
    $response = $this->actingAs($this->admin, 'platform')->post(PANEL."/tenants/{$this->tenant->id}/impersonate");
    $vencido = str($response->headers->get('X-Inertia-Location') ?? $response->headers->get('Location'))->afterLast('/');
    $this->travel(2)->minutes();
    app('auth')->forgetGuards();
    $this->get(LOCAL."/impersonate/{$vencido}")->assertForbidden();
});
