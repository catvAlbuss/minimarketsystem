<?php

use App\Branding\Branding;
use Database\Seeders\SystemSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Marca de cada minimarket (docs/03): color con contraste asegurado, logo y portada sin SVG.
 */

beforeEach(function () {
    $this->seed(SystemSeeder::class);
    Storage::fake('public');
});

test('la administración general guarda la marca y el panel la recibe', function () {
    $root = staffUser('root');

    $this->actingAs($root)->post(route('branding.update'), [
        'primary_color' => '#0A7A3B', 'tagline' => 'Tu bodega de confianza', 'whatsapp' => '987654321',
        'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
    ])->assertSessionHasNoErrors();

    $branding = $this->tenant->fresh()->branding;
    expect($branding['primary_color'])->toBe('#0a7a3b');
    Storage::disk('public')->assertExists($branding['logo_path']);

    $this->actingAs($root)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('tenant.branding.primary_color', '#0a7a3b')
            ->where('tenant.branding.tagline', 'Tu bodega de confianza'));

    expect($this->actingAs($root)->get(route('dashboard'))->getContent())->toContain('--brand:#0a7a3b');
});

test('el personal de una sede no cambia la marca, y no se aceptan SVG ni colores inválidos', function () {
    $admin = staffUser('administrator', ['branch_id' => makeBranch('Tienda')->id]);
    $this->actingAs($admin)->post(route('branding.update'), ['primary_color' => '#000000'])->assertForbidden();

    $root = staffUser('root');
    $this->actingAs($root)->post(route('branding.update'), ['primary_color' => 'red'])->assertSessionHasErrors('primary_color');
    $this->actingAs($root)->post(route('branding.update'), [
        'primary_color' => '#112233', 'logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
    ])->assertSessionHasErrors('logo');
});

test('un color de marca muy claro se oscurece hasta leerse sobre blanco', function () {
    $tenant = $this->tenant;
    $tenant->update(['branding' => ['primary_color' => '#fff176']]); // amarillo claro

    $branding = Branding::of($tenant->fresh());
    expect($branding->accessibleColor())->not->toBe('#fff176')
        ->and($branding->css())->toContain('--brand-foreground:');
});

test('la administración general cambia el nombre de la tienda y el ticket lo usa; la dirección web no cambia', function () {
    $root = staffUser('root');
    $slug = $this->tenant->slug;
    $sale = makeSale(makeBranch('Tienda'));

    $this->actingAs($root)->post(route('branding.update'), ['name' => '  Bodega   Rosa ', 'primary_color' => '#112233'])
        ->assertSessionHasNoErrors();

    expect($this->tenant->fresh())->name->toBe('Bodega Rosa')->slug->toBe($slug);
    $this->actingAs($root)->get(route('sales.ticket', $sale))->assertOk()->assertSee('Bodega Rosa');
});

test('el nombre de la tienda no queda vacío, y si no se envía se conserva', function () {
    $root = staffUser('root');
    $name = $this->tenant->name;

    $this->actingAs($root)->post(route('branding.update'), ['name' => ' ', 'primary_color' => '#112233'])
        ->assertSessionHasErrors('name');
    $this->actingAs($root)->post(route('branding.update'), ['primary_color' => '#112233'])->assertSessionHasNoErrors();

    expect($this->tenant->fresh()->name)->toBe($name);
});
