<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Models\Branch;
use App\Models\Buy;
use App\Models\Products;
use App\Models\Provider;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DashboardController extends Controller
{
    use HasBranchScope;

    public function index()
    {
        /** @var \App\Models\User $user */
        $user     = auth()->user();
        $isGlobal = $user->isGlobalRole();
        $branchId = $user->scopedBranchId();
        $role     = $user->role;

        // ── Base queries scoped by branch ───────────────────────────────
        $salesQ    = Sale::query();
        $productsQ = Products::query()->where('state', 'active');
        $buysQ     = Buy::query();

        if (! $isGlobal && $branchId) {
            $salesQ->whereHas(
                'saleDetails.product.category',
                fn($q) => $q->where('id_branches', $branchId)
            );
            $productsQ->whereHas(
                'category',
                fn($q) => $q->where('id_branches', $branchId)
            );
            $buysQ->whereHas(
                'buyDetails.product.category',
                fn($q) => $q->where('id_branches', $branchId)
            );
        }

        // ── Stats ────────────────────────────────────────────────────────
        $todaySales   = (clone $salesQ)->whereDate('created_at', today())->count();
        $todayRevenue = (clone $salesQ)->whereDate('created_at', today())->sum('total');
        $totalRevenue = (clone $salesQ)->sum('total');
        $lowStock     = (clone $productsQ)->where('stock', '<=', 5)->count();
        $totalProds   = (clone $productsQ)->count();
        $withDiscount = (clone $productsQ)->where('promotion_discount', '>', 0)->count();

        // ── Role-specific data ───────────────────────────────────────────
        $roleData = [];

        // Cliente: own orders stats
        if ($role === 'cliente') {
            $roleData['my_orders_count'] = Sale::where('id_customers', $user->id)->count();
            $roleData['my_total_spent'] = Sale::where('id_customers', $user->id)->sum('total');
            $roleData['my_recent_orders'] = Sale::where('id_customers', $user->id)
                ->with('saleDetails.product')
                ->latest()
                ->take(5)
                ->get();
        }

        // Cajero/Asistente: pending approvals count
        if (in_array($role, ['cashier', 'asistente', 'cajero'])) {
            $roleData['pending_sales'] = Sale::where('status', 'pending_activation')->count();
            $roleData['pending_buys'] = Buy::where('state', 'pending')->count();
        }

        // Logistic: inventory summary
        if ($role === 'logistic') {
            $roleData['categories_count'] = \App\Models\Category::count();
            $roleData['providers_count'] = Provider::count();
        }

        // Admin+: staff performance preview
        if ($user->can('view staff performance')) {
            $roleData['top_sellers'] = User::whereHas('sales')
                ->withCount('sales')
                ->orderByDesc('sales_count')
                ->take(5)
                ->get(['id', 'name', 'lastname']);
        }

        // ── Branches (global = all; scoped = only theirs) ───────────────
        $branchesQ = Branch::withCount(['categories', 'users']);
        if (! $isGlobal && $branchId) {
            $branchesQ->where('id', $branchId);
        }
        $branches = $branchesQ->get(['id', 'name', 'address', 'state', 'opening_time', 'closing_time']);

        // ── Role label ──────────────────────────────────────────────────
        $roleLabel = $user->getRoleNames()->first()
            ?? $user->role
            ?? 'sin rol';

        // Si es cliente, mostrar dashboard personalizado
        if ($role === 'cliente') {
            $myOrders = Sale::where('id_customers', $user->id)
                ->with(['saleDetails.product', 'user'])
                ->latest()
                ->take(10)
                ->get();

            $ordersCount = Sale::where('id_customers', $user->id)->count();
            $totalSpent = Sale::where('id_customers', $user->id)->sum('total');
            $pendingDeliveries = Sale::where('id_customers', $user->id)
                ->where('delivery_type', 'delivery')
                ->where('status', '!=', 'delivered')
                ->count();

            return Inertia::render('CustomerDashboard', [
                'myOrders' => $myOrders,
                'ordersCount' => $ordersCount,
                'totalSpent' => round((float) $totalSpent, 2),
                'pendingDeliveries' => $pendingDeliveries,
                'roleLabel' => $roleLabel,
                'userRole' => $role,
            ]);
        }

        return Inertia::render('Dashboard', [
            'stats' => [
                'today_sales'   => $todaySales,
                'today_revenue' => round((float) $todayRevenue, 2),
                'total_revenue' => round((float) $totalRevenue, 2),
                'low_stock'     => $lowStock,
                'total_products' => $totalProds,
                'with_discount' => $withDiscount,
            ],
            'roleData'   => $roleData,
            'branches'   => $branches,
            'userBranch' => $user->branch
                ? ['id' => $user->branch->id, 'name' => $user->branch->name]
                : null,
            'isGlobal'   => $isGlobal,
            'roleLabel'  => $roleLabel,
            'userRole'   => $role,
        ]);
    }

    // ==================== REPORTES PARA ADMINISTRADORES ====================

    /**
     * Reporte de ventas por período
     */
    public function salesReport()
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();
        abort_unless($user->can('view reports'), 403, 'No tienes permiso para ver reportes');

        $isGlobal = $user->isGlobalRole();
        $branchId = $user->scopedBranchId();

        $salesQ = Sale::query()->with(['customer', 'user', 'saleDetails.product']);

        if (! $isGlobal && $branchId) {
            $salesQ->whereHas('saleDetails.product.category', fn($q) => $q->where('id_branches', $branchId));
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
        /** @var \App\Models\User $user */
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
            ->with('product')
            ->groupBy('id_products')
            ->orderByDesc('total_sold');

        if (! $isGlobal && $branchId) {
            $topProductsQ->whereHas('product.category', fn($q) => $q->where('id_branches', $branchId));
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
        /** @var \App\Models\User $user */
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
            ->with('provider')
            ->groupBy('id_provider')
            ->orderByDesc('total_buys');

        if (! $isGlobal && $branchId) {
            $providersQ->whereHas('buyDetails.product.category', fn($q) => $q->where('id_branches', $branchId));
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
        /** @var \App\Models\User $user */
        $user = auth()->user();
        abort_unless($user->can('view staff performance'), 403);

        $isGlobal = $user->isGlobalRole();
        $branchId = $user->scopedBranchId();

        $staffQ = User::query()
            ->withCount('sales')
            ->withSum('sales', 'total')
            ->whereHas('sales');

        if (! $isGlobal && $branchId) {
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
        /** @var \App\Models\User $user */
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
        /** @var \App\Models\User $user */
        $user = auth()->user();
        abort_unless($user->can('view analytics'), 403);

        $topCombos = SaleDetail::query()
            ->whereHas('product', fn($q) => $q->where('promotion_discount', '>', 0))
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
        /** @var \App\Models\User $user */
        $user = auth()->user();
        abort_unless($user->can('view staff performance'), 403);

        $isGlobal = $user->isGlobalRole();
        $branchId = $user->scopedBranchId();

        $staffQ = User::query()
            ->select('id', 'name', 'lastname', 'email')
            ->withCount(['sales' => fn($q) => $q->whereMonth('created_at', now()->month)])
            ->withSum(['sales' => fn($q) => $q->whereMonth('created_at', now()->month)], 'total');

        if (! $isGlobal && $branchId) {
            $staffQ->where('branch_id', $branchId);
        }

        $staff = $staffQ->orderByDesc('sales_count')->take(10)->get();

        return response()->json(['data' => $staff]);
    }
}
