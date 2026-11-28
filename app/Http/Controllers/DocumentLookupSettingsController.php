<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Documents\DocumentProviders;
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
 * Cuenta de consultas de DNI del minimarket (docs/11 §3): la administración general elige json.pe o
 * apisperu, pega su token y la tienda paga su propio consumo. Al guardar se prueba el token con el RUC de
 * SUNAT (una consulta). El token se guarda cifrado y nunca vuelve completo al navegador.
 */
class DocumentLookupSettingsController extends Controller
{
    use HasBranchScope;

    /** RUC de la propia SUNAT: existe siempre, sirve para probar el token sin datos personales. */
    private const PROBE_RUC = '20131312955';

    public function edit(): Response
    {
        abort_unless($this->isGlobalUser(), 403, 'Solo la administración general configura las consultas de DNI.');
        $setting = DocumentLookupSetting::query()->first();
        $period = now('America/Lima')->format('Y-m');
        $usage = DB::table('document_lookup_usage')->where('period', $period)
            ->selectRaw('coalesce(sum(queries), 0) as queries, coalesce(sum(cache_hits), 0) as cache_hits')->first();

        return Inertia::render('settings/DocumentLookup', [
            'settings' => [
                'provider' => $setting?->provider,
                'token_hint' => $setting?->tokenHint(),
                'enabled' => (bool) $setting?->enabled,
            ],
            'providers' => collect(DocumentProviders::CATALOG)->map(fn (array $info, string $key) => ['id' => $key, ...$info])->values(),
            'usage' => [
                'period' => $period,
                'queries' => (int) $usage->queries,
                'cache_hits' => (int) $usage->cache_hits,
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
