<?php

namespace App\Reports;

use App\Models\Branch;
use App\Models\Buy;
use App\Models\CashSession;
use App\Models\Expense;
use App\Models\InventoryStock;
use App\Models\Products;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Rentabilidad del minimarket para gerencia y administración: ingresos, costo de lo vendido (con el
 * costo guardado en cada línea al vender), ganancia bruta, gastos externos y ganancia neta; además por
 * día, por sede, cuadre de caja, personal y proveedores. Una sede o todas; siempre en un rango de fechas
 * (índices por fecha, sin recorrer la historia).
 */
final class ProfitReport
{
    /**
     * Agrupa y suma con alias explícitos (pluck() no admite expresiones SQL como clave).
     *
     * @return array<string, float>
     */
    private static function sumBy(Builder $query, string $keyExpression, string $valueExpression): array
    {
        return $query->toBase()
            ->selectRaw("{$keyExpression} AS group_key, {$valueExpression} AS group_value")
            ->groupByRaw($keyExpression)
            ->get()
            ->mapWithKeys(fn ($row) => [(string) $row->group_key => (float) $row->group_value])
            ->all();
    }

    /** Diferencia de arqueo que se considera "cuadra" (redondeo de monedas). */
    public const CASH_TOLERANCE = 1.0;

    public function __construct(private readonly ReportPeriod $period, private readonly ?int $branchId) {}

    /** @return Builder<Sale> */
    private function sales(): Builder
    {
        $query = Sale::query()->whereNotIn('sales.status', Sale::STOCK_RELEASED_STATUSES);
        $this->period->apply($query, 'sales.created_at');

        return $query->when($this->branchId, fn ($q) => $q->where('sales.branch_id', $this->branchId));
    }

    /** @return Builder<Expense> */
    private function expenses(): Builder
    {
        $query = Expense::query();
        $this->period->apply($query, 'spent_at');

        return $query->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId));
    }

    /**
     * @return array{revenue: float, cost: float, gross: float, expenses: float, net: float, sales: int, margin: float|null}
     */
    public function summary(): array
    {
        $revenue = (float) $this->sales()->sum('sales.total');
        $cost = (float) SaleDetail::query()
            ->joinSub($this->sales()->select('sales.id'), 'period_sales', 'period_sales.id', '=', 'sale_details.id_sales')
            ->sum(DB::raw('sale_details.quantity * sale_details.unit_cost'));
        $expenses = (float) $this->expenses()->sum('amount');
        $gross = $revenue - $cost;

        return [
            'revenue' => round($revenue, 2),
            'cost' => round($cost, 2),
            'gross' => round($gross, 2),
            'expenses' => round($expenses, 2),
            'net' => round($gross - $expenses, 2),
            'sales' => $this->sales()->count(),
            'margin' => $revenue > 0 ? round(($gross - $expenses) / $revenue * 100, 1) : null,
        ];
    }

    /**
     * Lo invertido en mercadería en el período (docs/04 §14): compras recibidas, por la fecha en que
     * entraron al stock (pedidos de Compras y «Llegó mercadería»).
     */
    public function invested(): float
    {
        $query = Buy::query()->whereNotNull('received_at');
        $this->period->apply($query, 'received_at');

        return round((float) $query->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))->sum('total'), 2);
    }

    /**
     * Lo que hay en el almacén hoy (no depende del período): cuánto costó y en cuánto se vendería, y
     * cuántos productos con stock no tienen costo (la ganancia sale incompleta sin él).
     *
     * @return array{at_cost: float, at_price: float, to_earn: float, without_cost: int}
     */
    public function stockValue(): array
    {
        $row = InventoryStock::query()
            ->join('products', 'products.id', '=', 'inventory_stocks.product_id')
            ->whereNull('products.deleted_at')
            ->where('products.state', 'active')
            ->where('inventory_stocks.quantity', '>', 0)
            ->when($this->branchId, fn ($q) => $q->where('inventory_stocks.branch_id', $this->branchId))
            ->selectRaw('COALESCE(SUM(inventory_stocks.quantity * products.cost_price), 0) AS at_cost')
            // Mismo precio que cobra la caja: lista menos la promoción en % (Pricing::finalUnitPrice).
            ->selectRaw('COALESCE(SUM(inventory_stocks.quantity * products.unit_price * (100 - LEAST(GREATEST(products.promotion_discount, 0), 100)) / 100.0), 0) AS at_price')
            ->first();

        // Mismo criterio que el filtro «Sin costo» de Productos: activos del catálogo de la sede, sin costo.
        $withoutCost = Products::query()
            ->where('state', 'active')
            ->where('cost_price', '<=', 0)
            ->when($this->branchId, fn ($q) => $q->carriedBy($this->branchId))
            ->count();

        $atCost = round((float) $row->at_cost, 2);
        $atPrice = round((float) $row->at_price, 2);

        return ['at_cost' => $atCost, 'at_price' => $atPrice, 'to_earn' => round($atPrice - $atCost, 2), 'without_cost' => $withoutCost];
    }

    /**
     * Ganancia de cada día del período (para el gráfico de barras: ganó o perdió).
     *
     * @return list<array{date: string, revenue: float, cost: float, expenses: float, net: float}>
     */
    public function byDay(): array
    {
        // Ingresos con el total de cada venta (incluye delivery), igual que el resumen; costo por sus líneas.
        $revenueByDay = self::sumBy($this->sales(), 'DATE(sales.created_at)', 'SUM(sales.total)');
        $costByDay = self::sumBy(SaleDetail::query()
            ->joinSub($this->sales()->select('sales.id', 'sales.created_at'), 'period_sales', 'period_sales.id', '=', 'sale_details.id_sales'),
            'DATE(period_sales.created_at)', 'SUM(sale_details.quantity * sale_details.unit_cost)');
        $expenses = self::sumBy($this->expenses(), 'DATE(spent_at)', 'SUM(amount)');

        $days = [];
        for ($day = $this->period->from; $day <= $this->period->to; $day = $day->addDay()) {
            $key = $day->toDateString();
            $revenue = $revenueByDay[$key] ?? 0.0;
            $cost = $costByDay[$key] ?? 0.0;
            $spent = $expenses[$key] ?? 0.0;
            $days[] = ['date' => $key, 'revenue' => round($revenue, 2), 'cost' => round($cost, 2), 'expenses' => round($spent, 2), 'net' => round($revenue - $cost - $spent, 2)];
        }

        return $days;
    }

    /**
     * Cada sede: ventas, ganancia neta y cómo le va a su caja.
     *
     * @return list<array{id: int, name: string, revenue: float, gross: float, expenses: float, net: float, cash_difference: float, open_cash: int}>
     */
    public function byBranch(): array
    {
        $branches = Branch::query()->when($this->branchId, fn ($q) => $q->whereKey($this->branchId))->orderBy('id')->get(['id', 'name', 'state']);

        $revenue = self::sumBy($this->sales(), 'sales.branch_id', 'SUM(sales.total)');
        $cost = self::sumBy(SaleDetail::query()
            ->joinSub($this->sales()->select('sales.id', 'sales.branch_id'), 'period_sales', 'period_sales.id', '=', 'sale_details.id_sales'),
            'period_sales.branch_id', 'SUM(sale_details.quantity * sale_details.unit_cost)');
        $expenses = self::sumBy($this->expenses(), 'branch_id', 'SUM(amount)');
        $cashDifference = self::sumBy($this->period->apply(CashSession::query(), 'opened_at')->whereNotNull('closed_at'), 'branch_id', 'SUM(difference)');
        $openCash = self::sumBy(CashSession::query()->open(), 'branch_id', 'COUNT(*)');

        return $branches->map(function (Branch $branch) use ($revenue, $cost, $expenses, $cashDifference, $openCash) {
            $gross = (float) ($revenue[$branch->id] ?? 0) - (float) ($cost[$branch->id] ?? 0);

            return [
                'id' => $branch->id,
                'name' => $branch->name,
                'active' => $branch->state === 'active',
                'revenue' => round((float) ($revenue[$branch->id] ?? 0), 2),
                'gross' => round($gross, 2),
                'expenses' => round((float) ($expenses[$branch->id] ?? 0), 2),
                'net' => round($gross - (float) ($expenses[$branch->id] ?? 0), 2),
                'cash_difference' => round((float) ($cashDifference[$branch->id] ?? 0), 2),
                'open_cash' => (int) ($openCash[$branch->id] ?? 0),
            ];
        })->values()->all();
    }

    /**
     * Cuadre de caja del período: turnos cerrados, cuántos cuadraron, faltantes y sobrantes, y los
     * últimos turnos con su diferencia.
     *
     * @return array<string, mixed>
     */
    public function cash(): array
    {
        $closed = $this->period->apply(CashSession::query(), 'opened_at')
            ->whereNotNull('closed_at')
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId));

        return [
            'closed' => (clone $closed)->count(),
            'balanced' => (clone $closed)->whereRaw('ABS(difference) <= ?', [self::CASH_TOLERANCE])->count(),
            'shortage' => round((float) (clone $closed)->where('difference', '<', 0)->sum('difference'), 2),
            'surplus' => round((float) (clone $closed)->where('difference', '>', 0)->sum('difference'), 2),
            'open' => CashSession::query()->open()->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))->count(),
            'recent' => (clone $closed)->with(['user:id,name,lastname', 'branch:id,name'])->latest('closed_at')->limit(6)
                ->get(['id', 'branch_id', 'user_id', 'closed_at', 'expected_cash', 'counted_cash', 'difference']),
        ];
    }

    /**
     * Personal: ventas del período y si sus cajas cuadran ("apto": todos sus cierres dentro de la
     * tolerancia y al menos un cierre).
     *
     * @return list<array<string, mixed>>
     */
    public function staff(int $limit = 8): array
    {
        $sales = $this->sales()->groupBy('sales.id_users')
            ->get(['sales.id_users', DB::raw('COUNT(*) AS sales_count'), DB::raw('SUM(sales.total) AS revenue')])
            ->keyBy('id_users');
        $cash = $this->period->apply(CashSession::query(), 'opened_at')->whereNotNull('closed_at')
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))
            ->groupBy('user_id')
            ->get(['user_id', DB::raw('COUNT(*) AS closings'), DB::raw('SUM(ABS(difference)) AS off'), DB::raw('MAX(ABS(difference)) AS worst')])
            ->keyBy('user_id');

        $ids = $sales->keys()->merge($cash->keys())->unique();
        $users = User::query()->staff()->whereKey($ids)->get(['id', 'name', 'lastname', 'role'])->keyBy('id');

        return $users->map(fn (User $user) => [
            'id' => $user->id,
            'name' => trim($user->name.' '.$user->lastname),
            'role' => $user->role,
            'sales' => (int) ($sales[$user->id]->sales_count ?? 0),
            'revenue' => round((float) ($sales[$user->id]->revenue ?? 0), 2),
            'closings' => (int) ($cash[$user->id]->closings ?? 0),
            'cash_off' => round((float) ($cash[$user->id]->off ?? 0), 2),
            'fit' => isset($cash[$user->id]) && (float) $cash[$user->id]->worst <= self::CASH_TOLERANCE,
        ])->sortByDesc('revenue')->take($limit)->values()->all();
    }

    /**
     * Proveedores con más compras recibidas en el período.
     *
     * @return list<array{name: string, spent: float, buys: int}>
     */
    public function providers(int $limit = 5): array
    {
        $buys = Buy::query()->whereNotNull('received_at')
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId));
        $this->period->apply($buys, 'received_at');

        return $buys->with('provider:id,company_name')
            ->groupBy('id_provider')
            ->orderByDesc(DB::raw('SUM(total)'))
            ->limit($limit)
            ->get(['id_provider', DB::raw('SUM(total) AS spent'), DB::raw('COUNT(*) AS buys')])
            ->map(fn ($row) => ['name' => $row->id_provider === null ? 'Compras directas (sin proveedor)' : ($row->provider?->company_name ?? 'Proveedor eliminado'), 'spent' => round((float) $row->spent, 2), 'buys' => (int) $row->buys])
            ->all();
    }

    /** @return array<string, float> categoría => total */
    public function expensesByCategory(): array
    {
        return array_map(fn (float $total) => round($total, 2), self::sumBy($this->expenses(), 'category', 'SUM(amount)'));
    }
}
