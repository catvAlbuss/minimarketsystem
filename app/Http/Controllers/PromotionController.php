<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Models\Products;
use App\Models\Promotion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PromotionController extends Controller
{
    use HasBranchScope;

    public function index()
    {
        // Cada promoción es de una sucursal (ADR-010): el personal ve las de la suya.
        $promotions = Promotion::with(['product:id,name,unit_price,promotion_discount,image', 'branch:id,name'])
            ->when(! $this->isGlobalUser(), fn ($query) => $query->where('branch_id', $this->currentBranchId()))
            ->orderBy('name_promotion')
            ->get();

        return Inertia::render('promotions/index', [
            'promotions' => $promotions,
            'branches' => $this->availableBranches(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'item' => ['required', 'array', 'min:1'],
            'item.*.id' => ['required', 'exists:products,id'],
            'name_promotion' => ['required', 'string', 'max:255'],
            'image' => ['nullable', 'image', 'max:2048'],
            'price' => ['required', 'numeric', 'min:0'],
            'state' => ['required', 'in:active,inactive'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        // La promoción es de la sucursal del usuario (o la que elige un usuario global), y todos sus
        // productos deben manejarse en ella (S-H11, ADR-010).
        $branchId = $this->operatingBranchId($validated['branch_id'] ?? null);
        $this->ensureItemsCarriedBy($branchId, $validated['item']);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('promotions', 'public');
        }

        foreach ($validated['item'] as $item) {
            Promotion::create([
                'branch_id' => $branchId,
                'id_products' => $item['id'],
                'name_promotion' => $validated['name_promotion'],
                'image' => $imagePath,
                'price' => $validated['price'],
                'state' => $validated['state'],
            ]);
        }

        return to_route('promotions.index');
    }

    public function update(Request $request, string $id_promotion)
    {
        $promotion = Promotion::query()->findOrFail($id_promotion);
        $this->authorize('update', $promotion);
        $oldName = $promotion->getOriginal('name_promotion');
        $branchId = $promotion->branchId();

        $validated = $request->validate([
            'item' => ['required', 'array', 'min:1'],
            'item.*.id' => ['required', 'exists:products,id'],
            'name_promotion' => ['required', 'string', 'max:255'],
            'image' => ['nullable', 'image', 'max:2048'],
            'price' => ['required', 'numeric', 'min:0'],
            'state' => ['required', 'in:active,inactive'],
        ]);

        // Los productos nuevos deben manejarse en la sucursal de la promoción.
        $this->ensureItemsCarriedBy((int) $branchId, $validated['item']);

        // Resolve image
        $imagePath = Promotion::group($oldName, $branchId)->value('image');
        if ($request->hasFile('image')) {
            $oldPath = $this->promotionImagePathForDeletion($imagePath);
            if ($oldPath) {
                Storage::disk('public')->delete($oldPath);
            }
            $imagePath = $request->file('image')->store('promotions', 'public');
        }

        Promotion::group($oldName, $branchId)->delete();

        foreach ($validated['item'] as $prod) {
            Promotion::create([
                'branch_id' => $branchId,
                'id_products' => $prod['id'],
                'name_promotion' => $validated['name_promotion'],
                'image' => $imagePath,
                'price' => $validated['price'],
                'state' => $validated['state'],
            ]);
        }

        return to_route('promotions.index');
    }

    public function destroy(string $id_promotion)
    {
        $promotion = Promotion::query()->findOrFail($id_promotion);
        $this->authorize('delete', $promotion);
        $nameDelete = $promotion->name_promotion;
        $branchId = $promotion->branchId();

        // Delete image
        $imagePath = Promotion::group($nameDelete, $branchId)->value('image');
        $oldPath = $this->promotionImagePathForDeletion($imagePath);
        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        // Solo el grupo de esta sucursal: otra sucursal puede tener una promoción con el mismo nombre.
        Promotion::group($nameDelete, $branchId)->delete();

        return to_route('promotions.index');
    }

    /**
     * Todos los productos de la promoción se manejan en su sucursal.
     *
     * @param  list<array{id: int|string}>  $items
     */
    private function ensureItemsCarriedBy(int $branchId, array $items): void
    {
        $ids = collect($items)->pluck('id')->map(fn ($id) => (int) $id)->unique();
        if (Products::query()->whereIn('id', $ids)->carriedBy($branchId)->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'item' => 'Todos los productos de la promoción deben venderse en su sucursal.',
            ]);
        }
    }

    private function promotionImagePathForDeletion(?string $imagePath): ?string
    {
        if (! $imagePath) {
            return null;
        }

        $normalized = str_replace('\\', '/', $imagePath);

        if (str_starts_with($normalized, 'http://') || str_starts_with($normalized, 'https://')) {
            $path = parse_url($normalized, PHP_URL_PATH) ?? '';

            return $path ? ltrim(str_replace('/storage/', '', $path), '/') : null;
        }

        if (str_starts_with($normalized, '/storage/')) {
            return ltrim(str_replace('/storage/', '', $normalized), '/');
        }

        if (str_starts_with($normalized, 'storage/')) {
            return ltrim(substr($normalized, 8), '/');
        }

        if (str_starts_with($normalized, 'public/')) {
            return ltrim(substr($normalized, 7), '/');
        }

        return ltrim($normalized, '/');
    }
}
