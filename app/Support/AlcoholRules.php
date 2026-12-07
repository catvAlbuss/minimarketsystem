<?php

namespace App\Support;

use App\Models\Products;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Venta de bebidas alcohólicas (docs/04 §12): el horario que permite la ordenanza del distrito y las
 * fechas de ley seca (elecciones). Se aplica igual en la caja y en la tienda online. Sin reglas
 * guardadas no hay restricción, como antes. Las horas son de Lima (la app guarda en UTC).
 */
final class AlcoholRules
{
    public const TIMEZONE = 'America/Lima';

    /** Ley seca y otras fechas guardadas a la vez. */
    public const MAX_DRY_LAWS = 20;

    /**
     * @param  list<array{from: string, to: string, reason: string|null}>  $dryLaws
     */
    private function __construct(
        private readonly ?string $hoursFrom,
        private readonly ?string $hoursTo,
        private readonly array $dryLaws,
    ) {}

    public static function of(?Tenant $tenant): self
    {
        $data = is_array($tenant?->alcohol_rules) ? $tenant->alcohol_rules : [];
        $time = fn (mixed $value): ?string => is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : null;

        $dryLaws = [];
        foreach (is_array($data['dry_laws'] ?? null) ? $data['dry_laws'] : [] as $window) {
            if (is_array($window) && is_string($window['from'] ?? null) && is_string($window['to'] ?? null)) {
                $dryLaws[] = ['from' => $window['from'], 'to' => $window['to'], 'reason' => is_string($window['reason'] ?? null) ? $window['reason'] : null];
            }
        }

        return new self($time($data['hours_from'] ?? null), $time($data['hours_to'] ?? null), $dryLaws);
    }

    public static function current(): self
    {
        return self::of(app(TenantContext::class)->get());
    }

    /** Por qué no se puede vender alcohol en ese momento, o null si se puede. */
    public function blockedReason(?CarbonInterface $at = null): ?string
    {
        $local = CarbonImmutable::instance($at ?? now())->setTimezone(self::TIMEZONE);

        foreach ($this->dryLaws as $window) {
            $from = CarbonImmutable::parse($window['from'], self::TIMEZONE);
            $to = CarbonImmutable::parse($window['to'], self::TIMEZONE);
            if ($local->greaterThanOrEqualTo($from) && $local->lessThan($to)) {
                $reason = $window['reason'] ? " ({$window['reason']})" : '';

                return "Ley seca{$reason}: no se vende alcohol hasta el {$to->format('d/m')} a las {$to->format('H:i')}.";
            }
        }

        if ($this->hoursFrom !== null && $this->hoursTo !== null && $this->hoursFrom !== $this->hoursTo) {
            $now = $local->format('H:i');
            // 08:00–23:00 en el día, o 10:00–02:00 cruzando la medianoche.
            $allowed = $this->hoursFrom < $this->hoursTo
                ? $now >= $this->hoursFrom && $now < $this->hoursTo
                : $now >= $this->hoursFrom || $now < $this->hoursTo;
            if (! $allowed) {
                return "Fuera del horario para vender alcohol: se vende de {$this->hoursFrom} a {$this->hoursTo}.";
            }
        }

        return null;
    }

    /**
     * Detiene la venta si lleva alcohol y en este momento no se puede vender.
     *
     * @param  iterable<Products>  $products
     *
     * @throws ValidationException
     */
    public function ensureCanSell(iterable $products): void
    {
        foreach ($products as $product) {
            if (! $product->is_alcoholic) {
                continue;
            }
            $reason = $this->blockedReason();
            if ($reason !== null) {
                throw ValidationException::withMessages(['items' => "«{$product->name}» es bebida alcohólica. {$reason}"]);
            }
        }
    }

    /** @return array{hours_from: string|null, hours_to: string|null, dry_laws: list<array{from: string, to: string, reason: string|null}>} */
    public function toArray(): array
    {
        return ['hours_from' => $this->hoursFrom, 'hours_to' => $this->hoursTo, 'dry_laws' => $this->dryLaws];
    }
}
