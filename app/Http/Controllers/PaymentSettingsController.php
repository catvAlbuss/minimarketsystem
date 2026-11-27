<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Models\PaymentGatewaySetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Llaves de Culqi del minimarket (docs/14): las pega la administración general desde su panel de Culqi.
 * La secreta se guarda cifrada y nunca vuelve a mostrarse completa.
 */
class PaymentSettingsController extends Controller
{
    use HasBranchScope;

    public function edit(): Response
    {
        abort_unless($this->isGlobalUser(), 403, 'Solo la administración general configura los pagos en línea.');
        $settings = PaymentGatewaySetting::query()->where('provider', 'culqi')->first();
        $secret = (string) $settings?->secret_key;

        return Inertia::render('settings/Payments', [
            'settings' => [
                'public_key' => $settings?->public_key,
                'secret_hint' => $secret !== '' ? substr($secret, 0, 8).'••••'.substr($secret, -4) : null,
                'enabled' => (bool) $settings?->enabled,
                'test_mode' => (bool) $settings?->isTestMode(),
            ],
            'simulated' => config('services.payments_driver') === 'fake',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($this->isGlobalUser(), 403, 'Solo la administración general configura los pagos en línea.');
        $data = $request->validate([
            'public_key' => ['required', 'regex:/^pk_(test|live)_[A-Za-z0-9]{8,}$/'],
            'secret_key' => ['nullable', 'regex:/^sk_(test|live)_[A-Za-z0-9]{8,}$/'],
            'enabled' => ['required', 'boolean'],
        ], [
            'public_key.regex' => 'La llave pública empieza con pk_test_ o pk_live_ (cópiala del panel de Culqi).',
            'secret_key.regex' => 'La llave secreta empieza con sk_test_ o sk_live_.',
        ]);

        $settings = PaymentGatewaySetting::query()->firstOrNew(['provider' => 'culqi']);
        $secret = $data['secret_key'] ?? $settings->secret_key;
        if (blank($secret)) {
            throw ValidationException::withMessages(['secret_key' => 'Pega la llave secreta.']);
        }
        if (str_starts_with($data['public_key'], 'pk_test_') !== str_starts_with((string) $secret, 'sk_test_')) {
            throw ValidationException::withMessages(['secret_key' => 'Las dos llaves deben ser del mismo modo: ambas de prueba o ambas de producción.']);
        }

        $settings->fill(['public_key' => $data['public_key'], 'secret_key' => $secret, 'enabled' => $data['enabled']])->save();

        return back()->with('success', $data['enabled'] ? 'Pagos en línea activados.' : 'Llaves guardadas; los pagos en línea siguen apagados.');
    }
}
