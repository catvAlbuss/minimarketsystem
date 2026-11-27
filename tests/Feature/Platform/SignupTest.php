<?php

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TenantWelcome;
use App\Tenancy\TenantContext;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Fase 3.2: registro self-service de minimarkets en negocios.{dominio}.
 */

const SIGNUP = 'http://negocios.hyper.localhost';

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    $this->datos = [
        'business_name' => 'Bodega Rosita', 'slug' => 'bodega-rosita',
        'plan_id' => Plan::where('code', 'negocio-mensual')->value('id'),
        'owner_name' => 'Rosa Quispe', 'owner_email' => 'rosa@example.com',
        'owner_password' => 'Rosa-Segura-2026', 'owner_password_confirmation' => 'Rosa-Segura-2026', 'terms' => true,
    ];
});

test('la página de registro muestra los planes públicos mensuales', function () {
    $this->get(SIGNUP.'/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('signup/Register')
        ->has('plans', 4)
        ->where('plans.0.code', 'individual-mensual'));
});

test('un negocio crea su tienda: prueba gratuita, dueño, bienvenida y redirección a su login', function () {
    Notification::fake();

    $this->post(SIGNUP.'/', $this->datos)
        ->assertRedirect('http://bodega-rosita.hyper.localhost/login');

    $tenant = Tenant::where('slug', 'bodega-rosita')->sole();
    expect($tenant->subscription->status)->toBe(Subscription::TRIALING)
        ->and(app(TenantContext::class)->run($tenant, fn () => User::where('email', 'rosa@example.com')->sole()->hasRole('root')))->toBeTrue();

    Notification::assertSentOnDemand(TenantWelcome::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'rosa@example.com'
        && $n->loginUrl === 'http://bodega-rosita.hyper.localhost/login');

    app('auth')->forgetGuards();
    $this->post('http://bodega-rosita.hyper.localhost/login', ['email' => 'rosa@example.com', 'password' => 'Rosa-Segura-2026'])
        ->assertRedirect('http://bodega-rosita.hyper.localhost/dashboard');
});

test('subdominio en uso, reservado o mal formado no se acepta', function (string $slug) {
    $this->post(SIGNUP.'/', [...$this->datos, 'slug' => $slug])->assertSessionHasErrors('slug');
    expect(Tenant::where('slug', $slug)->exists())->toBe($slug === 'test');
})->with(['test', 'admin', 'negocios', 'Mayúsculas', 'con espacios', '-guion', 'ab']);

test('el verificador de subdominio responde en vivo', function () {
    $this->getJson(SIGNUP.'/slug-disponible?slug=test')->assertJson(['available' => false]);
    $this->getJson(SIGNUP.'/slug-disponible?slug=admin')->assertJson(['available' => false]);
    $this->getJson(SIGNUP.'/slug-disponible?slug=Bodega Nueva')->assertJson(['slug' => 'bodega-nueva', 'available' => true]);
});

test('sin aceptar términos o con un plan no público no se crea nada', function () {
    $privado = Plan::where('code', 'test-ilimitado')->value('id');

    $this->post(SIGNUP.'/', [...$this->datos, 'terms' => false])->assertSessionHasErrors('terms');
    $this->post(SIGNUP.'/', [...$this->datos, 'plan_id' => $privado])->assertSessionHasErrors('plan_id');

    expect(Tenant::where('slug', 'bodega-rosita')->exists())->toBeFalse();
});

test('con CAPTCHA configurado, el registro lo exige', function () {
    config(['services.turnstile.secret_key' => 'secreto']);
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

    $this->post(SIGNUP.'/', [...$this->datos, 'captcha_token' => 'falso'])->assertSessionHasErrors('captcha_token');
    expect(Tenant::where('slug', 'bodega-rosita')->exists())->toBeFalse();
});

test('el registro está limitado por IP', function () {
    Notification::fake();
    foreach (['uno', 'dos', 'tres'] as $slug) {
        $this->post(SIGNUP.'/', [...$this->datos, 'slug' => "tienda-{$slug}"])->assertRedirect();
    }

    $this->post(SIGNUP.'/', [...$this->datos, 'slug' => 'tienda-cuatro'])->assertTooManyRequests();
});

test('el registro solo existe en negocios.* y no expone rutas de tiendas', function () {
    $this->get('http://localhost/slug-disponible?slug=x')->assertNotFound();
    $this->get(SIGNUP.'/login')->assertNotFound();
    $this->get(SIGNUP.'/dashboard')->assertNotFound();
});
