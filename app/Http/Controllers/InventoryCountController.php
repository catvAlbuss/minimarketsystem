<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\ApplyInventoryCount;
use App\Actions\Inventory\RecordCountScan;
use App\Actions\Products\CreateProduct;
use App\Catalog\BarcodeCatalog;
use App\Catalog\ProductCodeResolver;
use App\Catalog\SimilarProducts;
use App\Concerns\HasBranchScope;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryCount;
use App\Models\InventoryCountLine;
use App\Models\ProductBarcode;
use App\Models\Products;
use App\Support\Barcode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Conteo de inventario por escaneo (docs/04 §8): se escanea cada producto con la pistola (o la cámara del
 * celular), se escribe cuántos hay, y al final la diferencia con el sistema entra al kardex. Un código que
 * no está en el catálogo se da de alta ahí mismo, con el nombre sugerido por su EAN.
 */
class InventoryCountController extends Controller
{
    use HasBranchScope;

    public function index(Request $request): Response
    {
        $branches = $this->isGlobalUser() ? Branch::query()->where('state', 'active')->orderBy('name')->get(['id', 'name']) : collect();
        $branchId = $this->currentBranchId()
            ?? ($request->filled('branch_id') ? $branches->firstWhere('id', (int) $request->query('branch_id'))?->id : null)
            ?? ($branches->count() === 1 ? $branches->first()->id : null);

        $count = $branchId === null ? null : InventoryCount::query()->where('branch_id', $branchId)->where('status', InventoryCount::OPEN)->first();

        return Inertia::render('inventory/Count', [
            'branches' => $branches,
            'branchId' => $branchId,
            'branchName' => $branchId === null ? null : Branch::query()->whereKey($branchId)->value('name'),
            'count' => $count === null ? null : $this->summary($count),
            'history' => $branchId === null ? [] : InventoryCount::query()->where('branch_id', $branchId)->where('status', '!=', InventoryCount::OPEN)
                ->with('starter:id,name')->latest('id')->limit(10)->get()
                ->map(fn (InventoryCount $past): array => [
                    'id' => $past->id,
                    'status' => $past->status,
                    'status_label' => InventoryCount::LABELS[$past->status],
                    'started_by' => $past->starter?->name,
                    'closed_at' => $past->closed_at?->toIso8601String(),
                    'adjusted_products' => $past->adjusted_products,
                ]),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'canCreateProducts' => $request->user()->can('create products'),
            'canEditProducts' => $request->user()->can('edit products'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $branchId = $this->operatingBranchId($request->input('branch_id'));

        try {
            // En su propia (sub)transacción: si choca con el índice único, no aborta la transacción exterior.
            DB::transaction(fn () => InventoryCount::query()->create(['branch_id' => $branchId, 'status' => InventoryCount::OPEN, 'started_by' => $request->user()->id]));
        } catch (UniqueConstraintViolationException) {
            // Otra persona lo abrió al mismo tiempo: se usa ese, todos cuentan en el mismo.
        }

        return to_route('inventory.counts.index', ['branch_id' => $branchId]);
    }

    /** Un escaneo: suma unidades al producto, o avisa que el código no existe (con nombre sugerido). */
    public function scan(Request $request, InventoryCount $count, ProductCodeResolver $resolver, BarcodeCatalog $catalog, SimilarProducts $similar, RecordCountScan $record): JsonResponse
    {
        $this->authorize('scan', $count);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $match = $resolver->resolve($data['code']);
        if ($match === null) {
            $code = Barcode::normalize($data['code']);

            $suggestion = $catalog->suggest($code);
            $canAttach = Barcode::isValid($code) && $request->user()->can('edit products');

            return response()->json([
                'status' => 'unknown',
                'code' => $code,
                'valid' => Barcode::isValid($code),
                'suggestion' => $suggestion,
                // «¿Es otro sabor de…?» (docs/04 §10): solo quien puede editar la ficha del producto.
                'similar' => $canAttach ? $similar->for($suggestion['name'] ?? null) : [],
            ]);
        }

        $line = $record->handle($count, $match['product_id'], add: $data['quantity'] * $match['units_per_pack']);

        return response()->json(['status' => 'counted', 'added' => $data['quantity'] * $match['units_per_pack'], ...$this->line($line)]);
    }

    /** Corrección: el total contado de un producto, tal cual. */
    public function setLine(Request $request, InventoryCount $count, Products $product, RecordCountScan $record): JsonResponse
    {
        $this->authorize('scan', $count);
        $data = $request->validate(['counted' => ['required', 'integer', 'min:0', 'max:1000000']]);

        return response()->json($this->line($record->handle($count, $product->id, set: $data['counted'])));
    }

    /** Alta rápida de un código desconocido: nombre y precio, y queda contado. */
    public function createProduct(Request $request, InventoryCount $count, CreateProduct $create, RecordCountScan $record): JsonResponse
    {
        $this->authorize('scan', $count);
        abort_unless($request->user()->can('create products'), 403, 'Tu usuario no puede crear productos.');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', function (string $attribute, mixed $value, \Closure $fail): void {
                $code = Barcode::normalize((string) $value);
                if (! Barcode::isValid($code)) {
                    $fail('Ese código no es válido: vuelve a escanearlo.');
                } elseif (Products::withTrashed()->where('code', $code)->exists() || ProductBarcode::query()->where('barcode', $code)->exists()) {
                    $fail('Ese código ya pertenece a otro producto.');
                }
            }],
            'name' => ['required', 'string', 'max:255'],
            'unit_price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'counted' => ['required', 'integer', 'min:0', 'max:1000000'],
            'id_categories' => ['nullable', Rule::exists('categories', 'id')],
            // Solo la foto sugerida por Open Food Facts (nunca una URL arbitraria).
            'image_url' => ['nullable', 'string', 'max:500', 'starts_with:https://images.openfoodfacts.org/'],
        ], [
            'name.required' => 'Escribe el nombre del producto.',
            'unit_price.required' => 'Escribe el precio (0 si aún no lo sabes).',
        ]);

        $product = DB::transaction(function () use ($data, $count, $create, $record): Products {
            $price = round((float) $data['unit_price'], 2);
            $product = $create->handle([
                'code' => Barcode::normalize($data['code']),
                'name' => $data['name'],
                'id_categories' => $data['id_categories'] ?? null,
                'unit_price' => $price,
                'higher_price' => 0,
                'stock' => 0,
                'promotion_discount' => 0,
                // Sin precio no se vende: queda inactivo hasta que se lo pongan en Productos.
                'state' => $price > 0 ? 'active' : 'inactive',
            ], null, $count->branch_id);
            if (filled($data['image_url'] ?? null)) {
                $product->forceFill(['image' => $data['image_url']])->save();
            }
            $record->handle($count, $product->id, set: (int) $data['counted']);

            return $product;
        });

        $line = InventoryCountLine::query()->where('inventory_count_id', $count->id)->where('product_id', $product->id)->sole();

        return response()->json(['status' => 'created', 'added' => (int) $data['counted'], ...$this->line($line)]);
    }

    /** Revisión antes de aplicar: cada producto contado con su diferencia. */
    public function review(InventoryCount $count): JsonResponse
    {
        $this->authorize('view', $count);

        $lines = InventoryCountLine::query()->where('inventory_count_id', $count->id)
            ->with('product:id,code,name,image,unit_price,cost_price,deleted_at')
            ->orderByDesc('updated_at')->get()
            ->map(fn (InventoryCountLine $line): array => $this->line($line));

        return response()->json(['summary' => $this->summary($count), 'lines' => $lines]);
    }

    public function apply(Request $request, InventoryCount $count, ApplyInventoryCount $apply): RedirectResponse
    {
        $this->authorize('close', $count);
        $data = $request->validate(['uncounted' => ['required', 'in:keep,zero']]);

        if (! $count->lines()->exists()) {
            throw ValidationException::withMessages(['uncounted' => 'Todavía no se contó ningún producto.']);
        }

        $adjusted = $apply->handle($count, $data['uncounted'] === 'zero');

        return to_route('inventory.counts.index', ['branch_id' => $count->branch_id])
            ->with('success', $adjusted === 0 ? 'Conteo aplicado: el stock ya coincidía.' : 'Conteo aplicado: se ajustó el stock de '.trans_choice('{1} 1 producto|[2,*] :count productos', $adjusted).'.');
    }

    public function cancel(InventoryCount $count): RedirectResponse
    {
        $this->authorize('close', $count);
        $count->update(['status' => InventoryCount::CANCELLED, 'closed_by' => auth()->id(), 'closed_at' => now()]);

        return to_route('inventory.counts.index', ['branch_id' => $count->branch_id])->with('success', 'Conteo anulado: el stock no cambió.');
    }

    /** @return array{id: int, branch_id: int, started_at: string, counted_products: int, counted_units: int, catalog_products: int, with_difference: int} */
    private function summary(InventoryCount $count): array
    {
        $totals = DB::table('inventory_count_lines')->where('inventory_count_id', $count->id)
            ->selectRaw('count(*) AS products, coalesce(sum(counted), 0) AS units, count(*) FILTER (WHERE counted <> system_at_scan) AS diff')
            ->first();

        return [
            'id' => $count->id,
            'branch_id' => $count->branch_id,
            'started_at' => $count->created_at->toIso8601String(),
            'counted_products' => (int) $totals->products,
            'counted_units' => (int) $totals->units,
            'with_difference' => (int) $totals->diff,
            // Productos que maneja la sucursal: la meta del conteo de toda la tienda.
            'catalog_products' => DB::table('inventory_stocks')->where('branch_id', $count->branch_id)
                ->whereExists(fn ($q) => $q->from('products')->whereColumn('products.id', 'inventory_stocks.product_id')->whereNull('deleted_at'))->count(),
        ];
    }

    /** @return array{product: array{id: int, code: string, name: string, image: ?string}, counted: int, system: int, difference: int} */
    private function line(InventoryCountLine $line): array
    {
        $product = $line->product;

        return [
            'product' => ['id' => $product->id, 'code' => $product->code, 'name' => $product->name, 'image' => $product->image],
            'counted' => $line->counted,
            'system' => $line->system_at_scan,
            'difference' => $line->counted - $line->system_at_scan,
        ];
    }
}
