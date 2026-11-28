<?php

namespace App\Http\Controllers;

use App\Billing\Entitlements;
use App\Concerns\HasBranchScope;
use App\Documents\DocumentProviders;
use App\Documents\IncludedLookupProvider;
use App\Documents\LookupUnavailable;
use App\Models\DocumentLookupSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Consultas DNI del minimarket (docs/11 §3): muestra las incluidas en su plan (cuenta de Hyper en
 * APIsPERU) y su consumo del mes. Opcionalmente, la administración general conecta su propia cuenta de
 * APIsPERU o json.pe para no tener tope; ese token se prueba con el RUC de SUNAT (una consulta), se guarda
 * cifrado y nunca vuelve completo al navegador.
 */
class DocumentLookupSettingsController extends Controller
{
    use HasBranchScope;

    /** RUC de la propia SUNAT: existe siempre, sirve para probar el token sin datos personales. */
    private const PROBE_RUC = '20131312955';

    public function edit(Entitlements $entitlements): Response
    {
        abort_unless($this->isGlobalUser(), 403, 'Solo la administración general configura las consultas de DNI.');
        $setting = DocumentLookupSetting::query()->first();
        $period = now('America/Lima')->format('Y-m');
        $usage = DB::table('document_lookup_usage')->where('period', $period)->get(['provider', 'queries', 'cache_hits']);
        $ownActive = $setting !== null && $setting->enabled;

        return Inertia::render('settings/DocumentLookup', [
            'included' => [
                'plan' => $entitlements->subscription()?->plan?->name,
                'quota' => $entitlements->monthlyQuota('dni_lookups'),
                'used' => (int) $usage->firstWhere('provider', IncludedLookupProvider::NAME)?->queries,
                'available' => filled(config('services.apisperu.token')),
                'in_use' => ! $ownActive,
            ],
            'settings' => [
                'provider' => $setting?->provider,
                'token_hint' => $setting?->tokenHint(),
                'enabled' => (bool) $setting?->enabled,
            ],
            'providers' => collect(DocumentProviders::CATALOG)->map(fn (array $info, string $key) => ['id' => $key, ...$info])->values(),
            'usage' => [
                'period' => $period,
                'own_queries' => (int) $usage->where('provider', $setting?->provider)->sum('queries'),
                'cache_hits' => (int) $usage->sum('cache_hits'),
            ],
            'simulated' => config('services.documents_driver') === 'fake' && ! app()->isProduction(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($this->isGlobalUser(), 403, 'Solo la administración general configura las consultas de DNI.');
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(DocumentProviders::CATALOG))],
            'token' => ['nullable', 'string', 'min:20', 'max:2000', 'regex:/^[A-Za-z0-9._\-]+$/'],
            'enabled' => ['required', 'boolean'],
        ], [
            'token.min' => 'Ese token es muy corto: cópialo completo desde tu panel.',
            'token.regex' => 'Pega solo el token, sin espacios ni comillas.',
        ]);

        $setting = DocumentLookupSetting::query()->firstOrNew();
        $token = $data['token'] ?? ($setting->provider === $data['provider'] ? $setting->token : null);
        if (blank($token)) {
            throw ValidationException::withMessages(['token' => 'Pega el token de tu cuenta.']);
        }

        if ($data['enabled'] && filled($data['token'] ?? null)) {
            $this->probe($data['provider'], $token);
        }

        $setting->fill(['provider' => $data['provider'], 'token' => $token, 'enabled' => $data['enabled']])->save();

        return back()->with('success', $data['enabled'] ? 'Consulta de DNI conectada.' : 'Token guardado; la consulta de DNI sigue apagada.');
    }

    /** Una consulta de prueba: si el token no sirve, no se guarda. */
    private function probe(string $provider, string $token): void
    {
        try {
            $company = DocumentProviders::make($provider, $token)->company(self::PROBE_RUC);
        } catch (LookupUnavailable) {
            $company = null;
        }

        if ($company === null) {
            throw ValidationException::withMessages(['token' => 'Probamos el token y no respondió. Revisa que esté completo, vigente y con consultas disponibles.']);
        }
    }
}
