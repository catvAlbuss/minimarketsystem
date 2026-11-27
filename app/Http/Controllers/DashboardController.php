<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Models\Branch;
use App\Models\Buy;
use App\Models\Category;
use App\Models\Products;
use App\Models\Provider;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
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
        $productsQ = Products::query()->where('state', 'active');
        $buysQ = Buy::query();

        if (! $isGlobal) {
            $salesQ->where('branch_id', $branchId);
            $productsQ->whereHas('category', fn ($q) => $q->where('id_branches', $branchId));
            $buysQ->where('branch_id', $branchId);
        }

        // ── Stats ────────────────────────────────────────────────────────
        $todaySales = (clone $salesQ)->whereDate('created_at', today())->count();
        $todayRevenue = (clone $salesQ)->whereDate('created_at', today())->sum('total');
        $totalRevenue = (clone $salesQ)->sum('total');
        $lowStock = (clone $productsQ)->where('stock', '<=', 5)->count();
        $totalProds = (clone $productsQ)->count();
        $withDiscount = (clone $productsQ)->where('promotion_discount', '>', 0)->count();

        // ── Role-specific data ───────────────────────────────────────────
        $roleData = [];

        // Cajero/Asistente: pending approvals count
        if (in_array($role, ['cashier', 'asistente', 'cajero'])) {
            $roleData['pending_sales'] = (clone $salesQ)->where('status', 'pending_activation')->count();
            $roleData['pending_buys'] = (clone $buysQ)->where('payment_status', 'pending')->count();
        }

        // Logistic: inventory summary
        if ($role === 'logistic') {
            $roleData['categories_count'] = Category::count();
            $roleData['providers_count'] = Provider::count();
        }

        // Admin+: staff performance preview
        if ($user->can('view staff performance')) {
            // select() ANTES de withCount: si no, withCount agrega users.* y get([...]) ignora la lista
            // de columnas (se filtraban DNI, dirección y datos de planilla del personal).
            $roleData['top_sellers'] = User::select('id', 'name', 'lastname')
                ->whereHas('sales')
                ->when(! $isGlobal, fn ($q) => $q->where('branch_id', $branchId))
                ->withCount('sales')
                ->orderByDesc('sales_count')
                ->take(5)
                ->get();
        }

        // ── Branches (global = all; scoped = only theirs) ───────────────
        $branchesQ = Branch::select('id', 'name', 'address', 'state', 'opening_time', 'closing_time')
            ->withCount(['categories', 'users']);
        if (! $isGlobal) {
            $branchesQ->where('id', $branchId);
        }
        $branches = $branchesQ->get();

        // ── Role label ──────────────────────────────────────────────────
        $roleLabel = $user->getRoleNames()->first()
            ?? $user->role
            ?? 'sin rol';

        return Inertia::render('Dashboard', [
            'stats' => [
                'today_sales' => $todaySales,
                'today_revenue' => round((float) $todayRevenue, 2),
                'total_revenue' => round((float) $totalRevenue, 2),
                'low_stock' => $lowStock,
                'total_products' => $totalProds,
                'with_discount' => $withDiscount,
            ],
            'roleData' => $roleData,
            'branches' => $branches,
            'userBranch' => $user->branch
                ? ['id' => $user->branch->id, 'name' => $user->branch->name]
                : null,
            'isGlobal' => $isGlobal,
            'roleLabel' => $roleLabel,
            'userRole' => $role,
        ]);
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
     * Reporte de ventas por período
     */
    public function salesReport()
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view reports'), 403, 'No tienes permiso para ver reportes');

        $isGlobal = $user->isGlobalRole();
        $branchId = $user->scopedBranchId();

        // Consulta agregada por día: sin relaciones (antes cargaba cliente, usuario y detalles para nada).
        $salesQ = Sale::query()->whereNotIn('status', ['rejected']);

        if (! $isGlobal) {
            $salesQ->where('branch_id', $branchId);
        }

        $salesByDay = $salesQ->select(
            DB::raw('DATE(created_at) as date'),
            DB::raw('COUNT(*) as count'),
            DB::raw('SUM(total) as total')
        )
            ->groupBy('date')
            ->orderByDesc('date')
            ->take(30)
            ->get();

        return Inertia::render('reports/SalesReport', [
            'salesByDay' => $salesByDay,
        ]);
    }

    /**
     * Reporte de productos más vendidos
     */
    public function productsReport()
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view reports') || $user->can('view analytics'), 403);

        $isGlobal = $user->isGlobalRole();
        $branchId = $user->scopedBranchId();

        $topProductsQ = SaleDetail::query()
            ->select(
                'id_products',
                DB::raw('SUM(quantity) as total_sold'),
                DB::raw('SUM(sub_total) as total_revenue')
            )
            ->with('product:id,name,code')
            ->groupBy('id_products')
            ->orderByDesc('total_sold');

        if (! $isGlobal) {
            $topProductsQ->whereHas('sale', fn ($q) => $q->where('branch_id', $branchId));
        }

        $topProducts = $topProductsQ->take(20)->get();

        return Inertia::render('reports/ProductsReport', [
            'topProducts' => $topProducts,
        ]);
    }

    /**
     * Reporte de proveedores más utilizados
     */
    public function providersReport()
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view reports'), 403);

        $isGlobal = $user->isGlobalRole();
        $branchId = $user->scopedBranchId();

        $providersQ = Buy::query()
            ->select(
                'id_provider',
                DB::raw('COUNT(*) as total_buys'),
                DB::raw('SUM(total) as total_spent')
            )
            ->with('provider:id,company_name,ruc')
            ->groupBy('id_provider')
            ->orderByDesc('total_buys');

        if (! $isGlobal) {
            $providersQ->where('branch_id', $branchId);
        }

        $topProviders = $providersQ->take(20)->get();

        return Inertia::render('reports/ProvidersReport', [
            'topProviders' => $topProviders,
        ]);
    }

    /**
     * Reporte de rendimiento del personal
     */
    public function staffReport()
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view staff performance'), 403);

        $isGlobal = $user->isGlobalRole();
        $branchId = $user->scopedBranchId();

        $staffQ = User::query()
            ->select('id', 'name', 'lastname', 'branch_id')
            ->withCount('sales')
            ->withSum('sales', 'total')
            ->whereHas('sales');

        if (! $isGlobal) {
            $staffQ->where('branch_id', $branchId);
        }

        $staffPerformance = $staffQ->orderByDesc('sales_count')->get();

        return Inertia::render('reports/StaffReport', [
            'staffPerformance' => $staffPerformance,
        ]);
    }

    /**
     * Top productos más vendidos (API endpoint)
     */
    public function topProducts()
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view analytics'), 403);

        $isGlobal = $user->isGlobalRole();
        $branchId = $user->scopedBranchId();

        $topProducts = SaleDetail::query()
            ->select(
                'id_products',
                DB::raw('SUM(quantity) as total_sold')
            )
            ->with(['product:id,name,code'])
            ->when(! $isGlobal, fn ($q) => $q->whereHas('sale', fn ($sale) => $sale->where('branch_id', $branchId)))
            ->groupBy('id_products')
            ->orderByDesc('total_sold')
            ->take(10)
            ->get();

        return response()->json(['data' => $topProducts]);
    }

    /**
     * Top combos/promociones más vendidos
     */
    public function topCombos()
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view analytics'), 403);

        $isGlobal = $user->isGlobalRole();
        $branchId = $user->scopedBranchId();

        $topCombos = SaleDetail::query()
            ->whereHas('product', fn ($q) => $q->where('promotion_discount', '>', 0))
            ->when(! $isGlobal, fn ($q) => $q->whereHas('sale', fn ($sale) => $sale->where('branch_id', $branchId)))
            ->select(
                'id_products',
                DB::raw('SUM(quantity) as total_sold'),
                DB::raw('SUM(discount) as total_discount')
            )
            ->with(['product:id,name,promotion_discount'])
            ->groupBy('id_products')
            ->orderByDesc('total_sold')
            ->take(10)
            ->get();

        return response()->json(['data' => $topCombos]);
    }

    /**
     * Rendimiento del personal (API endpoint)
     */
    public function staffPerformance()
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view staff performance'), 403);

        $isGlobal = $user->isGlobalRole();
        $branchId = $user->scopedBranchId();

        $staffQ = User::query()
            ->select('id', 'name', 'lastname')
            ->withCount(['sales' => fn ($q) => $q->whereMonth('created_at', now()->month)])
            ->withSum(['sales' => fn ($q) => $q->whereMonth('created_at', now()->month)], 'total');

        if (! $isGlobal) {
            $staffQ->where('branch_id', $branchId);
        }

        $staff = $staffQ->orderByDesc('sales_count')->take(10)->get();

        return response()->json(['data' => $staff]);
    }
}
