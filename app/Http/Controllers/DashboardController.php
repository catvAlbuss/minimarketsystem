<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Models\Branch;
use App\Models\Buy;
use App\Models\CashSession;
use App\Models\Expense;
use App\Models\InventoryStock;
use App\Models\Products;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\StockTransfer;
use App\Models\User;
use App\Reports\ProfitReport;
use App\Reports\ReportPeriod;
use App\Tenancy\TenantCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    use HasBranchScope;

    public function index()
    {
        /** @var User $user */
        $user = auth()->user();
        $role = $user->role;

        // Cliente: su panel con SUS pedidos. Antes se filtraba con el id del usuario en lugar del id
        // de su ficha de cliente y veía los pedidos de otra persona (S-H2).
        if ($role === 'cliente') {
            return $this->customerDashboard($user);
        }

        $isGlobal = $user->isGlobalRole();
        $branchId = $user->scopedBranchId(); // 403 si es personal sin sucursal (falla cerrado)

        // ── Base queries scoped by branch ───────────────────────────────
        $salesQ = Sale::query();
        // Productos del catálogo; con sucursal, los que ella maneja (ADR-010).
        $productsQ = Products::query()->where('state', 'active');
        // Stock bajo: hasta el mínimo de cada producto (low_stock_at), no un número fijo.
        $stockQ = InventoryStock::query()->whereHas('product', fn ($q) => $q->where('state', 'active')->whereColumn('inventory_stocks.quantity', '<=', 'products.low_stock_at'));
        $buysQ = Buy::query();

        if (! $isGlobal) {
            $salesQ->where('branch_id', $branchId);
            $productsQ->carriedBy($branchId);
            $stockQ->where('branch_id', $branchId);
            $buysQ->where('branch_id', $branchId);
        }

        // ── Stats ────────────────────────────────────────────────────────
        // Cacheados 60 s por alcance (todas las sucursales o una): varias personas abriendo el panel
        // no repiten las mismas sumas. Las ventas no invalidan: el panel tolera un minuto de atraso.
        $stats = app(TenantCache::class)->remember('dashboard', 'stats:'.($isGlobal ? 'all' : $branchId), 60, function () use ($salesQ, $productsQ, $stockQ): array {
            // Rangos con >= y < para usar el índice por fecha; sin sumar toda la historia en cada carga.
            $today = ReportPeriod::today()->apply((clone $salesQ)->whereNotIn('status', Sale::STOCK_RELEASED_STATUSES))
                ->selectRaw('COUNT(*) as sales_count, COALESCE(SUM(total), 0) as revenue')->first();
            $monthRevenue = ReportPeriod::currentMonth()->apply((clone $salesQ)->whereNotIn('status', Sale::STOCK_RELEASED_STATUSES))->sum('total');

            return [
                'today_sales' => (int) $today->sales_count,
                'today_revenue' => round((float) $today->revenue, 2),
                'month_revenue' => round((float) $monthRevenue, 2),
                // Global: filas de sucursal con stock bajo (un producto puede faltar en varias sedes).
                'low_stock' => (clone $stockQ)->count(),
                'total_products' => (clone $productsQ)->count(),
                'with_discount' => (clone $productsQ)->where('promotion_discount', '>', 0)->count(),
            ];
        });

        // ── Panel según el rol (lo que a cada uno le importa ver primero) ─────
        $view = $this->dashboardView($user);
        $scopeKey = $isGlobal ? 'all' : (string) $branchId;

        return Inertia::render('Dashboard', [
            'view' => $view,
            'stats' => $stats,
            'executive' => $view === 'executive' ? $this->executiveData($isGlobal ? null : $branchId, $scopeKey) : null,
            'cashier' => $view === 'cashier' ? $this->cashierData($user, (int) $branchId) : null,
            'logistics' => $view === 'logistics' ? $this->logisticsData($isGlobal ? null : $branchId) : null,
            'branches' => Branch::query()->orderBy('id')->get(['id', 'name', 'state']),
            'userBranch' => $user->branch ? ['id' => $user->branch->id, 'name' => $user->branch->name] : null,
            'isGlobal' => $isGlobal,
            'roleLabel' => self::ROLE_LABELS[$role] ?? $user->getRoleNames()->first() ?? $role,
            'userName' => $user->name,
        ]);
    }

    public const ROLE_LABELS = [
        'root' => 'Dueño',
        'managment' => 'Gerencia',
        'administrator_general' => 'Administración general',
        'logistic_general' => 'Logística general',
        'administrator' => 'Administración de sede',
        'logistic' => 'Logística',
        'cashier' => 'Caja',
        'asistente' => 'Asistente',
    ];

    /**
     * Gerencia y administración ven si el negocio es rentable; caja ve su turno; logística, el stock.
     */
    private function dashboardView(User $user): string
    {
        return match (true) {
            in_array($user->role, ['logistic', 'logistic_general'], true) => 'logistics',
            in_array($user->role, ['cashier', 'cajero', 'asistente'], true) => 'cashier',
            $user->can('view reports') => 'executive',
            default => 'cashier',
        };
    }

    /**
     * Rentabilidad: hoy, el mes contra el mes anterior (mismos días), los últimos 14 días, sedes, caja,
     * personal, proveedores y gastos. Cacheado 60 s por alcance.
     *
     * @return array<string, mixed>
     */
    private function executiveData(?int $branchId, string $scopeKey): array
    {
        return app(TenantCache::class)->remember('dashboard', 'executive:'.$scopeKey, 60, function () use ($branchId): array {
            $month = ReportPeriod::currentMonth();
            $previous = ReportPeriod::between($month->from->subMonthNoOverflow(), $month->to->subMonthNoOverflow());
            $monthReport = new ProfitReport($month, $branchId);
            $cash = $monthReport->cash();

            return [
                'today' => (new ProfitReport(ReportPeriod::today(), $branchId))->summary(),
                'month' => $monthReport->summary(),
                'previous_month' => (new ProfitReport($previous, $branchId))->summary(),
                'days' => (new ProfitReport(ReportPeriod::lastDays(14), $branchId))->byDay(),
                'branches' => $monthReport->byBranch(),
                'cash' => [...$cash, 'recent' => $cash['recent']->map(fn ($s) => [
                    'id' => $s->id,
                    'branch' => $s->branch?->name,
                    'branch_id' => $s->branch_id,
                    'cashier' => trim(($s->user?->name ?? '').' '.($s->user?->lastname ?? '')),
                    'closed_at' => $s->closed_at,
                    'difference' => (float) $s->difference,
                ])->all()],
                // «Mi negocio»: lo invertido en mercadería este mes y lo que hay en el almacén (docs/04 §15).
                'investment' => [
                    'month' => $monthReport->invested(),
                    'stock' => $monthReport->stockValue(),
                ],
                'staff' => $monthReport->staff(),
                'providers' => $monthReport->providers(),
                'expenses' => $monthReport->expensesByCategory(),
                'expense_labels' => Expense::CATEGORIES,
                'alerts' => [
                    'pending_orders' => Sale::query()->where('status', 'pending_activation')->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->count(),
                    'out_of_stock' => InventoryStock::query()->where('quantity', '<=', 0)->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                        ->whereHas('product', fn ($q) => $q->where('state', 'active'))->count(),
                ],
                'period' => $month->toArray(),
            ];
        });
    }

    /**
     * Caja: su turno (abierto o no), lo vendido hoy, pedidos online por confirmar en su sede.
     *
     * @return array<string, mixed>
     */
    private function cashierData(User $user, int $branchId): array
    {
        $session = CashSession::query()->open()->where('user_id', $user->id)->first();
        $today = ReportPeriod::today()->apply(Sale::query()->where('id_users', $user->id)->whereNotIn('status', Sale::STOCK_RELEASED_STATUSES));
        $totals = $session?->totalsByPaymentMethod();

        return [
            'session' => $session === null ? null : [
                'id' => $session->id,
                'opened_at' => $session->opened_at,
                'opening_amount' => (float) $session->opening_amount,
                'expected_cash' => $session->expectedCash($totals),
                'totals' => $totals,
                'expenses_total' => $session->expensesTotal(),
            ],
            'my_sales_today' => (clone $today)->count(),
            'my_revenue_today' => round((float) (clone $today)->sum('total'), 2),
            'pending_orders' => Sale::query()->where('status', 'pending_activation')->where('branch_id', $branchId)->count(),
        ];
    }

    /**
     * Logística: lo que falta, lo que está en camino entre sedes y las compras por recibir.
     *
     * @return array<string, mixed>
     */
    private function logisticsData(?int $branchId): array
    {
        return [
            'low_stock' => InventoryStock::query()
                ->join('products', 'products.id', '=', 'inventory_stocks.product_id')
                ->whereNull('products.deleted_at')->where('products.state', 'active')
                ->whereColumn('inventory_stocks.quantity', '<=', 'products.low_stock_at')
                ->when($branchId, fn ($q) => $q->where('inventory_stocks.branch_id', $branchId))
                ->orderBy('inventory_stocks.quantity')->orderBy('products.name')->limit(12)
                ->get(['products.id', 'products.name', 'products.code', 'products.low_stock_at', 'inventory_stocks.quantity', 'inventory_stocks.branch_id']),
            'in_transit' => StockTransfer::query()->where('status', StockTransfer::SENT)
                ->when($branchId, fn ($q) => $q->where(fn ($q) => $q->where('to_branch_id', $branchId)->orWhere('from_branch_id', $branchId)))
                ->with(['fromBranch:id,name', 'toBranch:id,name'])->withCount('items')->latest('id')->limit(8)
                ->get(['id', 'code', 'from_branch_id', 'to_branch_id', 'sent_at']),
            'pending_buys' => Buy::query()->whereNull('received_at')->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->with('provider:id,company_name')->latest('id')->limit(8)
                ->get(['id', 'voucher_number', 'id_provider', 'total', 'created_at']),
        ];
    }

    /**
     * Panel del cliente: solo pedidos de SU ficha de cliente (customers.user_id).
     * Sin ficha vinculada no ve ningún pedido.
     */
    private function customerDashboard(User $user): Response
    {
        $customerId = $user->customer?->id;
        $ordersQ = Sale::query()->when(
            $customerId === null,
            fn ($q) => $q->whereRaw('1 = 0'),
            fn ($q) => $q->where('id_customers', $customerId),
        );

        return Inertia::render('CustomerDashboard', [
            'myOrders' => (clone $ordersQ)
                ->with(['saleDetails.product', 'user:id,name'])
                ->latest()
                ->take(10)
                ->get(),
            'ordersCount' => (clone $ordersQ)->count(),
            'totalSpent' => round((float) (clone $ordersQ)->sum('total'), 2),
            'pendingDeliveries' => (clone $ordersQ)
                ->where('delivery_type', 'delivery')
                ->where('status', '!=', 'delivered')
                ->count(),
            'roleLabel' => $user->getRoleNames()->first() ?? $user->role ?? 'cliente',
            'userRole' => $user->role,
        ]);
    }

    // ==================== REPORTES PARA ADMINISTRADORES ====================

    /**
     * Ventas que cuentan como ingreso en reportes: no los pedidos rechazados ni expirados. Parte de
     * sales con el rango de fechas (índice por fecha) y, si el usuario es de una sucursal, la suya.
     *
     * @return Builder<Sale>
     */
    private function salesInPeriod(User $user, ReportPeriod $period): Builder
    {
        $query = Sale::query()->whereNotIn('sales.status', Sale::STOCK_RELEASED_STATUSES);
        $period->apply($query, 'sales.created_at');

        return $user->isGlobalRole() ? $query : $query->where('sales.branch_id', $user->scopedBranchId());
    }

    /**
     * Detalle de las ventas del período, agregado por producto: une sale_details con sales (JOIN) en
     * lugar de whereHas, para no recorrer todos los detalles de la historia.
     *
     * @return Builder<SaleDetail>
     */
    private function soldProducts(User $user, ReportPeriod $period): Builder
    {
        $sales = $this->salesInPeriod($user, $period)->select('sales.id');

        return SaleDetail::query()
            ->joinSub($sales, 'period_sales', 'period_sales.id', '=', 'sale_details.id_sales')
            ->groupBy('sale_details.id_products');
    }

    /**
     * Ventas por persona en el período, con el mismo formato que antes (name, lastname, sales_count,
     * sales_sum_total). Agrega desde sales: antes se contaba toda la historia de cada usuario.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function salesByStaff(User $user, ReportPeriod $period, ?int $limit = null): Collection
    {
        $rows = $this->salesInPeriod($user, $period)
            ->select('sales.id_users', DB::raw('COUNT(*) as sales_count'), DB::raw('SUM(sales.total) as sales_sum_total'))
            ->groupBy('sales.id_users')
            ->orderByDesc('sales_count')
            ->when($limit, fn ($q) => $q->limit($limit))
            ->get();

        $users = User::query()->whereKey($rows->pluck('id_users'))->get(['id', 'name', 'lastname', 'branch_id'])->keyBy('id');

        return $rows->filter(fn ($row) => $users->has($row->id_users))->map(fn ($row) => [
            'id' => $row->id_users,
            'name' => $users[$row->id_users]->name,
            'lastname' => $users[$row->id_users]->lastname,
            'branch_id' => $users[$row->id_users]->branch_id,
            'sales_count' => (int) $row->sales_count,
            'sales_sum_total' => round((float) $row->sales_sum_total, 2),
        ])->values();
    }

    /** Reporte de ventas por día del período. */
    public function salesReport(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view reports'), 403, 'No tienes permiso para ver reportes');

        $period = ReportPeriod::fromRequest($request);
        $salesByDay = $this->salesInPeriod($user, $period)
            ->select(DB::raw('DATE(sales.created_at) as date'), DB::raw('COUNT(*) as count'), DB::raw('SUM(sales.total) as total'))
            ->groupBy('date')
            ->orderByDesc('date')
            ->get();

        return Inertia::render('reports/SalesReport', [
            'salesByDay' => $salesByDay,
            'period' => $period->toArray(),
        ]);
    }

    /** Reporte de productos más vendidos del período. */
    public function productsReport(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view reports') || $user->can('view analytics'), 403);

        $period = ReportPeriod::fromRequest($request);
        $topProducts = $this->soldProducts($user, $period)
            ->select('sale_details.id_products', DB::raw('SUM(sale_details.quantity) as total_sold'), DB::raw('SUM(sale_details.sub_total) as total_revenue'))
            ->with(['product' => fn ($q) => $q->withTrashed()->select('id', 'name', 'code')])
            ->orderByDesc('total_sold')
            ->limit(20)
            ->get();

        return Inertia::render('reports/ProductsReport', [
            'topProducts' => $topProducts,
            'period' => $period->toArray(),
        ]);
    }

    /** Reporte de proveedores más utilizados en el período. */
    public function providersReport(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view reports'), 403);

        $period = ReportPeriod::fromRequest($request);
        $providersQ = Buy::query()
            ->select('id_provider', DB::raw('COUNT(*) as total_buys'), DB::raw('SUM(total) as total_spent'))
            ->with('provider:id,company_name,ruc')
            ->groupBy('id_provider')
            ->orderByDesc('total_buys')
            ->when(! $user->isGlobalRole(), fn ($q) => $q->where('branch_id', $user->scopedBranchId()));
        $period->apply($providersQ);

        return Inertia::render('reports/ProvidersReport', [
            'topProviders' => $providersQ->limit(20)->get(),
            'period' => $period->toArray(),
        ]);
    }

    /** Reporte de rendimiento del personal en el período. */
    public function staffReport(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view staff performance'), 403);

        $period = ReportPeriod::fromRequest($request);

        return Inertia::render('reports/StaffReport', [
            'staffPerformance' => $this->salesByStaff($user, $period),
            'period' => $period->toArray(),
        ]);
    }

    /** Top productos más vendidos (API, por defecto los últimos 30 días). */
    public function topProducts(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view analytics'), 403);

        $topProducts = $this->soldProducts($user, ReportPeriod::fromRequest($request))
            ->select('sale_details.id_products', DB::raw('SUM(sale_details.quantity) as total_sold'))
            ->with(['product' => fn ($q) => $q->withTrashed()->select('id', 'name', 'code')])
            ->orderByDesc('total_sold')
            ->limit(10)
            ->get();

        return response()->json(['data' => $topProducts]);
    }

    /** Top productos en promoción más vendidos (API, por defecto los últimos 30 días). */
    public function topCombos(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view analytics'), 403);

        $topCombos = $this->soldProducts($user, ReportPeriod::fromRequest($request))
            ->join('products', 'products.id', '=', 'sale_details.id_products')
            ->where('products.promotion_discount', '>', 0)
            ->select('sale_details.id_products', DB::raw('SUM(sale_details.quantity) as total_sold'), DB::raw('SUM(sale_details.discount) as total_discount'))
            ->with(['product' => fn ($q) => $q->withTrashed()->select('id', 'name', 'promotion_discount')])
            ->orderByDesc('total_sold')
            ->limit(10)
            ->get();

        return response()->json(['data' => $topCombos]);
    }

    /**
     * Rendimiento del personal en el mes en curso (API). Antes whereMonth() sumaba el mismo mes de
     * todos los años y no podía usar el índice por fecha.
     */
    public function staffPerformance()
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view staff performance'), 403);

        return response()->json(['data' => $this->salesByStaff($user, ReportPeriod::currentMonth(), 10)]);
    }
}
