<?php

namespace App\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Rango de fechas de un reporte, siempre acotado (Fase 2.4): sin él, cada reporte agregaba toda la
 * historia de ventas del minimarket (millones de filas con el tiempo).
 *
 * Se filtra con created_at >= inicio AND created_at < fin para que el índice por fecha sirva:
 * whereDate() y whereMonth() aplican una función a la columna y la base recorre la tabla entera.
 */
final readonly class ReportPeriod
{
    public const DEFAULT_DAYS = 30;

    public const MAX_DAYS = 366;

    private function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
    ) {}

    /** Lee ?from=YYYY-MM-DD&to=YYYY-MM-DD; por defecto, los últimos 30 días hasta hoy. */
    public static function fromRequest(Request $request): self
    {
        $validated = Validator::make($request->only(['from', 'to']), [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ])->validate();

        $to = isset($validated['to']) ? CarbonImmutable::parse($validated['to']) : CarbonImmutable::today();
        $from = isset($validated['from']) ? CarbonImmutable::parse($validated['from']) : $to->subDays(self::DEFAULT_DAYS - 1);

        // Un rango demasiado largo se recorta al máximo, contado hacia atrás desde "hasta".
        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            $from = $to->subDays(self::MAX_DAYS - 1);
        }

        return new self($from->startOfDay(), $to->startOfDay());
    }

    public static function today(): self
    {
        return new self(CarbonImmutable::today(), CarbonImmutable::today());
    }

    public static function lastDays(int $days): self
    {
        return new self(CarbonImmutable::today()->subDays($days - 1), CarbonImmutable::today());
    }

    public static function between(CarbonImmutable $from, CarbonImmutable $to): self
    {
        return new self($from->startOfDay(), $to->startOfDay());
    }

    public static function currentMonth(): self
    {
        return new self(CarbonImmutable::today()->startOfMonth(), CarbonImmutable::today());
    }

    /**
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public function apply(Builder $query, string $column = 'created_at'): Builder
    {
        return $query->where($column, '>=', $this->from)->where($column, '<', $this->to->addDay());
    }

    /** @return array{from: string, to: string} */
    public function toArray(): array
    {
        return ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString()];
    }
}
