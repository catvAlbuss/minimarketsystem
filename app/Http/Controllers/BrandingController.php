<?php

namespace App\Http\Controllers;

use App\Branding\Branding;
use App\Concerns\HasBranchScope;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Nombre y marca de la tienda (docs/03): los edita la administración general del minimarket. Logo y portada en
 * PNG, JPG o WebP (sin SVG: puede llevar código). Guardar invalida la caché de la tienda.
 */
class BrandingController extends Controller
{
    use HasBranchScope;

    public function edit(TenantContext $context): Response
    {
        abort_unless($this->isGlobalUser(), 403, 'Solo la administración general cambia la marca de la tienda.');
        $tenant = $context->getOrFail();

        return Inertia::render('settings/Branding', [
            'branding' => Branding::of($tenant)->toArray(),
            'storeName' => $tenant->name,
        ]);
    }

    public function update(Request $request, TenantContext $context): RedirectResponse
    {
        abort_unless($this->isGlobalUser(), 403, 'Solo la administración general cambia la marca de la tienda.');
        if (is_string($request->input('name'))) {
            $request->merge(['name' => Str::squish($request->input('name'))]);
        }
        $data = $request->validate([
            // Opcional: una pantalla abierta antes de esta versión no lo envía.
            'name' => ['sometimes', 'required', 'string', 'min:3', 'max:100'],
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'tagline' => ['nullable', 'string', 'max:120'],
            'whatsapp' => ['nullable', 'regex:/^9\d{8}$/'],
            'opening_hours' => ['nullable', 'string', 'max:120'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'cover' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:3072'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_cover' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Escribe el nombre de la tienda.',
            'name.min' => 'El nombre debe tener al menos 3 letras.',
            'name.max' => 'El nombre puede tener hasta 100 letras.',
            'primary_color.regex' => 'Elige un color de la paleta.',
            'whatsapp.regex' => 'Escribe un celular de 9 dígitos que empiece con 9.',
        ]);

        $tenant = $context->getOrFail();
        $branding = is_array($tenant->branding) ? $tenant->branding : [];
        $directory = "tenants/{$tenant->id}/branding";

        foreach (['logo' => 'logo_path', 'cover' => 'cover_path'] as $field => $key) {
            $old = $branding[$key] ?? null;
            if ($request->hasFile($field)) {
                $branding[$key] = $request->file($field)->store($directory, 'public');
            } elseif ($request->boolean("remove_{$field}")) {
                $branding[$key] = null;
            }
            if ($old && ($branding[$key] ?? null) !== $old) {
                Storage::disk('public')->delete($old);
            }
        }

        $tenant->update(['name' => $data['name'] ?? $tenant->name, 'branding' => [
            ...$branding,
            'primary_color' => strtolower($data['primary_color']),
            'tagline' => $data['tagline'] ?? null,
            'whatsapp' => $data['whatsapp'] ?? null,
            'opening_hours' => $data['opening_hours'] ?? null,
        ]]);

        return back()->with('success', 'Listo: la tienda ya usa su nueva marca.');
    }
}
