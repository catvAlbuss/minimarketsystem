<?php

namespace Database\Seeders;

use App\Actions\Inventory\SendStockTransfer;
use App\Actions\Inventory\SettleStockTransfer;
use App\Actions\Purchases\ReceivePurchase;
use App\Actions\Sales\CreatePosSale;
use App\Actions\Storefront\PlaceOnlineOrder;
use App\Actions\Tenancy\CreateTenant;
use App\Inventory\StockLedger;
use App\Models\Branch;
use App\Models\Buy;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\InventoryStock;
use App\Models\Plan;
use App\Models\Products;
use App\Models\Promotion;
use App\Models\Provider;
use App\Models\StockMovement;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;
use Throwable;

/**
 * Empresa de prueba con 3 sedes para recorrer TODAS las vistas (local/testing; contraseña "password"):
 * "Minimarket Los Andes" en los-andes.hyper.localhost, plan Multisede, con su marca; personal por sede;
 * inventario distinto por sede; 21 días de ventas con turnos de caja cerrados (alguno con faltante),
 * gastos desde la caja y de la administración; compras, transferencias, pedidos online por confirmar
 * y la caja de hoy abierta. Usa las mismas acciones del sistema: el kardex, los costos y el arqueo cuadran.
 *
 * ./mini seed --class=MultisedeDemoSeeder   (si la empresa ya existe, no hace nada)
 */
class MultisedeDemoSeeder extends Seeder
{
    public const SLUG = 'los-andes';

    public const DAYS = 21;

    /** @var array<string, array{0: string, 1: string, 2: float, 3: float}> */
    private const BRANCHES = [
        'centro' => ['Sede Centro', 'Jr. de la Unión 452, Cercado de Lima', -12.0464, -77.0313],
        'norte' => ['Sede Norte', 'Av. Túpac Amaru 1180, Comas', -11.9431, -77.0603],
        'sur' => ['Sede Sur', 'Av. Pachacútec 2150, Villa María del Triunfo', -12.1624, -76.9553],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('MultisedeDemoSeeder solo se ejecuta en local o testing.');
        }
        if (Tenant::query()->where('slug', self::SLUG)->exists()) {
            $this->command?->info('Minimarket Los Andes ya existe: no se vuelve a sembrar.');

            return;
        }

        mt_srand(2026);
        $tenant = app(CreateTenant::class)->handle(self::SLUG, 'Minimarket Los Andes', [], [
            'name' => 'Rosa Quispe', 'email' => 'dueno@losandes.pe', 'password' => 'password',
        ], Plan::query()->where('code', 'multisede-mensual')->firstOrFail());

        $subscription = Subscription::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $subscription->forceFill(['status' => Subscription::ACTIVE, 'current_period_end' => now()->addMonth()])->save();
        $tenant->update(['branding' => [
            'primary_color' => '#0d7a4e',
            'tagline' => 'Del campo a tu mesa, en tres sedes de Lima',
            'whatsapp' => '987654321',
            'opening_hours' => 'Todos los días de 7:00 a 22:00',
        ]]);

        app(TenantContext::class)->run($tenant, function () {
            try {
                $this->seedCompany();
            } finally {
                Carbon::setTestNow();
                CarbonImmutable::setTestNow();
            }
        });

        $this->command?->info('Minimarket Los Andes listo: http://los-andes.hyper.localhost:8020 (dueno@losandes.pe / password).');
    }

    private function seedCompany(): void
    {
        // ── Sedes: la "Sucursal General" del alta pasa a ser la Sede Centro ─────────────
        $branches = [];
        foreach (self::BRANCHES as $key => [$name, $address, $lat, $lng]) {
            $branch = $key === 'centro' ? Branch::query()->orderBy('id')->firstOrFail() : new Branch;
            $branch->fill([
                'id_users' => User::query()->where('email', SystemUserSeeder::EMAIL)->value('id'),
                'name' => $name, 'address' => $address, 'lat' => $lat, 'lng' => $lng,
                'opening_time' => '07:00:00', 'closing_time' => '22:00:00', 'state' => 'active',
            ])->save();
            $branches[$key] = $branch;
        }

        // ── Personal ─────────────────────────────────────────────────────────────────
        $this->staff('Luis', 'Mamani', 'gerencia@losandes.pe', 'managment', null);
        $staff = [];
        foreach ($branches as $key => $branch) {
            $staff[$key] = [
                'admin' => $this->staff('Admin', ucfirst($key), "admin.{$key}@losandes.pe", 'administrator', $branch->id),
                'cajero' => $this->staff('Cajero', ucfirst($key), "cajero.{$key}@losandes.pe", 'cashier', $branch->id),
                'cajero2' => $this->staff('Cajera', ucfirst($key).' Tarde', "cajera2.{$key}@losandes.pe", 'cashier', $branch->id),
                'logistica' => $this->staff('Logística', ucfirst($key), "logistica.{$key}@losandes.pe", 'logistic', $branch->id),
            ];
        }

        // ── Catálogo (en la Sede Centro) y stock distinto en Norte y Sur ─────────────────
        // La hora real, antes de mover el reloj: lo de "hoy" no puede quedar en el futuro.
        $realNow = CarbonImmutable::now();
        $start = $realNow->startOfDay()->subDays(self::DAYS);
        $this->at($start->setTime(6, 0));
        $this->callWith(CategoriesTableSeeder::class);
        $this->callWith(ProductsTableSeeder::class);
        $ledger = app(StockLedger::class);
        $products = Products::query()->orderBy('id')->get();
        foreach (['norte', 'sur'] as $key) {
            foreach ($products as $index => $product) {
                if (($index + ($key === 'sur' ? 2 : 0)) % 5 === 4) {
                    continue; // cada sede maneja una parte distinta del catálogo
                }
                InventoryStock::query()->firstOrCreate(['branch_id' => $branches[$key]->id, 'product_id' => $product->id]);
                $ledger->move($product->id, $branches[$key]->id, mt_rand(18, 70), StockMovement::INITIAL, null, 'Stock inicial de la sede');
            }
        }

        $customers = $this->customers();
        $provider = Provider::query()->create([
            'id_products' => $products->first()->id, 'ruc' => '20512345678', 'company_name' => 'Distribuidora Andina SAC',
            'contact_person' => 'Carlos Huamán', 'phone' => 987111222, 'email' => 'ventas@distandina.pe', 'address' => 'Av. Argentina 3250, Callao',
            'category' => 'wholesaler', 'description_products' => 'Abarrotes, bebidas y lácteos', 'status' => 'active',
        ]);
        Provider::query()->create([
            'id_products' => $products->last()->id, 'ruc' => '20600111222', 'company_name' => 'Lácteos del Sur EIRL',
            'contact_person' => 'Mariela Torres', 'phone' => 987333444, 'email' => 'pedidos@lacteosdelsur.pe', 'address' => 'Arequipa',
            'category' => 'distributor', 'description_products' => 'Leche, yogur y quesos', 'status' => 'active',
        ]);

        // Promociones (combos) por sede.
        foreach ($branches as $key => $branch) {
            $carried = Products::query()->carriedBy($branch->id)->limit(2)->get();
            foreach ($carried as $product) {
                Promotion::query()->create(['branch_id' => $branch->id, 'id_products' => $product->id, 'name_promotion' => 'Combo desayuno '.ucfirst($key), 'price' => 9.9, 'state' => 'active']);
            }
        }

        // ── 21 días de operación ─────────────────────────────────────────────────────
        $createSale = app(CreatePosSale::class);
        $guest = Customer::query()->where('email', Customer::GUEST_EMAIL)->value('id');
        for ($day = 0; $day <= self::DAYS; $day++) {
            $date = $start->addDays($day);
            $isToday = $date->isSameDay($realNow);

            foreach ($branches as $key => $branch) {
                $cashier = $day % 2 === 0 ? $staff[$key]['cajero'] : $staff[$key]['cajero2'];
                $this->at($date->setTime(7, 5));
                $session = CashSession::query()->create(['branch_id' => $branch->id, 'user_id' => $cashier->id, 'opening_amount' => 100, 'opened_at' => now()]);

                $salesToday = $isToday ? mt_rand(4, 7) : mt_rand(8, 16) + ($key === 'centro' ? 6 : 0);
                for ($n = 0; $n < $salesToday; $n++) {
                    $hour = $isToday ? max(7, min($realNow->hour - 1, 7 + $n)) : 7 + intdiv($n * 14, $salesToday);
                    $this->at($date->setTime($hour, mt_rand(6, 59)));
                    $this->sell($createSale, $cashier, $branch, mt_rand(1, 100) <= 70 ? $guest : $customers[array_rand($customers)]);
                }

                // Gastos pagados con el efectivo de la caja (almuerzo casi siempre, pasajes a veces).
                $this->at($isToday ? $date->setTime(max(7, $realNow->hour - 1), 30) : $date->setTime(13, 30));
                $this->expense($branch, $session, $cashier, 'food', mt_rand(12, 18), 'Almuerzo del turno');
                if (mt_rand(1, 3) === 1) {
                    $this->expense($branch, $session, $cashier, 'transport', mt_rand(5, 12), 'Pasajes para recoger mercadería');
                }

                if (! $isToday) {
                    $this->at($date->setTime(21, 50));
                    $this->closeCash($session, $staff[$key]['admin'], $day);
                }
            }

            // Servicios y compras (administración), un par de veces por semana.
            if ($day % 7 === 3) {
                foreach ($branches as $key => $branch) {
                    $this->at($date->setTime(10, 0));
                    $this->expense($branch, null, $staff[$key]['admin'], 'services', mt_rand(80, 160), 'Luz y agua del local');
                    $this->purchase($branch, $provider, $staff[$key]['admin'], received: ! $isToday);
                }
            }
        }

        // ── Hoy: transferencias, compras por recibir y pedidos online por confirmar ─────
        $this->at($realNow->subMinutes(20));
        $send = app(SendStockTransfer::class);
        $settle = app(SettleStockTransfer::class);
        $centroProducts = Products::query()->inBranch($branches['centro']->id)->limit(12)->get()->filter(fn ($p) => $p->stock > 10)->values();
        $first = $send->handle($staff['centro']['logistica'], $branches['centro']->id, $branches['norte']->id, [$centroProducts[0]->id => 6, $centroProducts[1]->id => 4]);
        $settle->receive($first, $staff['norte']['logistica']);
        $second = $send->handle($staff['centro']['logistica'], $branches['centro']->id, $branches['sur']->id, [$centroProducts[2]->id => 5]);
        $settle->receive($second, $staff['sur']['logistica']);
        $send->handle($staff['centro']['logistica'], $branches['centro']->id, $branches['sur']->id, [$centroProducts[3]->id => 8, $centroProducts[4]->id => 3], 'Reposición para el fin de semana');
        $this->purchase($branches['norte'], $provider, $staff['norte']['admin'], received: false);

        $place = app(PlaceOnlineOrder::class);
        foreach (['sur', 'norte', 'centro'] as $index => $key) {
            $product = Products::query()->inBranch($branches[$key]->id)->get()->firstWhere(fn ($p) => $p->stock > 5);
            try {
                $place->handle([
                    'branch_id' => $branches[$key]->id,
                    'items' => [['product_id' => $product->id, 'quantity' => 2]],
                    'payment_method' => $index === 0 ? 'cash' : 'yape',
                    'operation_number' => $index === 0 ? null : '84'.mt_rand(100000, 999999),
                    'delivery_type' => 'store',
                    'customer' => ['dni' => (string) (70000000 + $index), 'name' => ['Carmen', 'José', 'Lucía'][$index], 'last_name' => 'Rojas', 'phone' => '98765432'.$index, 'email' => "cliente{$index}@ejemplo.pe", 'address' => 'Lima'],
                ], null, '127.0.0.1');
            } catch (Throwable) {
                // Pedido de ejemplo: si el stock no alcanza, se omite.
            }
        }
    }

    private function at(CarbonImmutable $moment): void
    {
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function staff(string $name, string $lastname, string $email, string $role, ?int $branchId): User
    {
        $user = User::query()->create([
            'name' => $name, 'lastname' => $lastname, 'dni' => mt_rand(40000000, 79999999), 'phone' => mt_rand(900000000, 999999999),
            'address' => 'Lima', 'email' => $email, 'password' => 'password', 'children' => '0', 'affiliate' => 'AFP',
            'insured' => 'EsSalud', 'work_modality' => 'fullTime', 'entry_date' => now()->subYear(), 'retention' => 'no',
            'entry_to_payroll' => 'yes', 'role' => $role, 'state' => 'active', 'branch_id' => $branchId,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->assignRole($role);

        return $user;
    }

    /** @return list<int> */
    private function customers(): array
    {
        $names = [['María', 'Flores'], ['Jorge', 'Ramos'], ['Ana', 'Chávez'], ['Pedro', 'Vargas'], ['Elena', 'Castillo'], ['Raúl', 'Gutiérrez'], ['Sofía', 'Mendoza'], ['Diego', 'Salazar']];
        $ids = [];
        foreach ($names as $index => [$name, $last]) {
            $ids[] = Customer::query()->create([
                'dni' => (string) (41000000 + $index * 1137), 'name' => $name, 'last_name' => $last, 'birthday' => '1988-0'.(($index % 9) + 1).'-15',
                'email' => strtolower("{$name}.{$last}@correo.pe"), 'phone' => '9'.mt_rand(10000000, 99999999), 'address' => 'Lima', 'state' => 'active',
            ])->id;
        }

        return $ids;
    }

    private function sell(CreatePosSale $createSale, User $cashier, Branch $branch, int $customerId): void
    {
        $products = Products::query()->inBranch($branch->id)->get()->filter(fn ($p) => $p->stock > 3)->shuffle()->take(mt_rand(1, 4));
        if ($products->isEmpty()) {
            return;
        }
        $methods = ['cash', 'cash', 'cash', 'yape', 'yape', 'plin', 'card'];

        try {
            $createSale->handle($cashier, [
                'id_customers' => $customerId,
                'payment_method' => $methods[array_rand($methods)],
                'voucher' => 'ticket',
                'items' => $products->map(fn ($p) => ['id' => $p->id, 'quantity' => mt_rand(1, min(3, $p->stock - 1))])->values()->all(),
            ]);
        } catch (Throwable) {
            // Venta de ejemplo sin stock suficiente: se omite.
        }
    }

    private function expense(Branch $branch, ?CashSession $session, User $user, string $category, float $amount, string $description): void
    {
        Expense::query()->create([
            'branch_id' => $branch->id, 'cash_session_id' => $session?->id, 'user_id' => $user->id,
            'category' => $category, 'amount' => $amount, 'description' => $description, 'spent_at' => now(),
        ]);
    }

    /** Cierre con arqueo: casi siempre cuadra; a veces falta o sobra un poco (para ver alertas). */
    private function closeCash(CashSession $session, User $closer, int $day): void
    {
        $totals = $session->totalsByPaymentMethod();
        $expenses = $session->expensesTotal();
        $expected = $session->expectedCash($totals, $expenses);
        $difference = match (true) {
            $day % 9 === 4 => -mt_rand(5, 20),
            $day % 11 === 6 => mt_rand(1, 4),
            default => 0,
        };
        $totals['expenses'] = ['count' => $session->expenses()->count(), 'total' => $expenses];
        $session->forceFill([
            'closed_by' => $closer->id, 'closed_at' => now(), 'totals' => $totals, 'expected_cash' => $expected,
            'counted_cash' => max(0, $expected + $difference), 'difference' => $difference,
            'notes' => $difference < 0 ? 'Faltó sencillo al cierre' : null,
        ])->save();
    }

    private function purchase(Branch $branch, Provider $provider, User $admin, bool $received): void
    {
        $products = Products::query()->carriedBy($branch->id)->inRandomOrder()->limit(4)->get();
        $buy = Buy::query()->create([
            'branch_id' => $branch->id, 'id_provider' => $provider->id, 'id_users' => $admin->id,
            'voucher_number' => 'F001-'.mt_rand(10000, 99999), 'total' => 0, 'payment_method' => 'cash',
            'payment_status' => $received ? 'delivered' : 'pending', 'date_time' => now(),
        ]);
        $total = 0;
        foreach ($products as $product) {
            $quantity = mt_rand(12, 36);
            $cost = round((float) $product->cost_price * (mt_rand(95, 108) / 100), 2);
            $buy->buyDetails()->create(['id_products' => $product->id, 'quantity' => $quantity, 'unit_price' => $cost, 'sub_total' => round($cost * $quantity, 2)]);
            $total += $cost * $quantity;
        }
        $buy->update(['total' => round($total, 2)]);

        if ($received) {
            app(ReceivePurchase::class)->handle($buy);
        }
    }
}
