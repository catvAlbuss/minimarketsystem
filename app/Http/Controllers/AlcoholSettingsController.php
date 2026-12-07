<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Support\AlcoholRules;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Venta de alcohol (docs/04 §12): horario que permite la ordenanza del distrito y fechas de ley seca. Lo
 * configura la administración general; la caja y la tienda online lo aplican (AlcoholRules).
 */
class AlcoholSettingsController extends Controller
{
    use HasBranchScope;

    public function edit(TenantContext $context): Response
    {
        abort_unless($this->isGlobalUser(), 403, 'Solo la administración general configura la venta de alcohol.');
        $rules = AlcoholRules::of($context->getOrFail());

        return Inertia::render('settings/Alcohol', [
            'rules' => $rules->toArray(),
            'blocked_now' => $rules->blockedReason(),
        ]);
    }

    public function update(Request $request, TenantContext $context): RedirectResponse
    {
        abort_unless($this->isGlobalUser(), 403, 'Solo la administración general configura la venta de alcohol.');
        $data = $request->validate([
            'hours_from' => ['nullable', 'required_with:hours_to', 'date_format:H:i'],
            'hours_to' => ['nullable', 'required_with:hours_from', 'date_format:H:i', 'different:hours_from'],
            'dry_laws' => ['nullable', 'array', 'max:'.AlcoholRules::MAX_DRY_LAWS],
            'dry_laws.*.from' => ['required', 'date_format:Y-m-d\TH:i'],
            'dry_laws.*.to' => ['required', 'date_format:Y-m-d\TH:i', 'after:dry_laws.*.from'],
            'dry_laws.*.reason' => ['nullable', 'string', 'max:60'],
        ], [
            'hours_from.required_with' => 'Indica desde qué hora se vende.',
            'hours_to.required_with' => 'Indica hasta qué hora se vende.',
            'hours_to.different' => 'La hora de inicio y la de cierre no pueden ser iguales.',
            'dry_laws.*.to.after' => 'La ley seca debe terminar después de empezar.',
        ]);

        // Las fechas ya pasadas se descartan: la lista queda con lo que viene.
        $now = CarbonImmutable::now(AlcoholRules::TIMEZONE);
        $dryLaws = collect($data['dry_laws'] ?? [])
            ->filter(fn (array $window): bool => CarbonImmutable::parse($window['to'], AlcoholRules::TIMEZONE)->greaterThan($now))
            ->sortBy('from')
            ->map(fn (array $window): array => [
                'from' => $window['from'],
                'to' => $window['to'],
                'reason' => filled($window['reason'] ?? null) ? trim($window['reason']) : null,
            ])
            ->values()
            ->all();

        $context->getOrFail()->update(['alcohol_rules' => [
            'hours_from' => $data['hours_from'] ?? null,
            'hours_to' => $data['hours_to'] ?? null,
            'dry_laws' => $dryLaws,
        ]]);

        return back()->with('success', 'Listo: la caja y la tienda online ya aplican estas reglas.');
    }
}
