<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CategoryController extends Controller
{
    use HasBranchScope;

    /** Categorías del catálogo del minimarket, compartidas por todas sus sucursales (ADR-010). */
    public function index()
    {
        return Inertia::render('categories/index', [
            'categories' => Category::query()->withCount('products')->orderBy('name')->get(['id', 'name', 'description']),
            'canManage' => $this->managesSharedCatalog(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->managesSharedCatalog(), 403, 'Solo la administración general agrega categorías al catálogo compartido.');
        $validatedData = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')],
            'description' => ['required', 'string', 'max:500'],
        ]);

        Category::create($validatedData);

        return to_route('categories.index');
    }

    /** Categoría nueva desde la ficha del producto, sin salir del formulario. */
    public function quickStore(Request $request): JsonResponse
    {
        abort_unless($this->managesSharedCatalog(), 403, 'Solo la administración general agrega categorías al catálogo compartido.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')],
        ], ['name.unique' => 'Ya existe una categoría con ese nombre.']);

        $category = Category::query()->create(['name' => trim($data['name']), 'description' => '']);

        return response()->json($category->only(['id', 'name']), 201);
    }

    public function update(Request $request, string $categoryid)
    {
        $category = Category::query()->findOrFail($categoryid);
        // Renombrar una categoría cambia el catálogo de todas las sucursales.
        abort_unless($this->managesSharedCatalog(), 403, 'Solo la administración general edita las categorías del catálogo.');

        $category->update($request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->ignore($category->id)],
            'description' => ['required', 'string', 'max:500'],
        ]));

        return to_route('categories.index');
    }

    public function destroy(string $categoryid)
    {
        $category = Category::query()->findOrFail($categoryid);
        abort_unless($this->managesSharedCatalog(), 403, 'Solo la administración general elimina categorías del catálogo.');

        // Los productos se borran en cascada con su categoría, y con ellos los detalles de las ventas
        // que los incluyen: se perdería historial de ventas. Primero hay que mover o desactivar los productos.
        // Incluye productos eliminados (soft delete): siguen referenciando la categoría en el historial.
        if ($category->products()->withTrashed()->exists()) {
            return back()->withErrors([
                'delete' => "No se puede eliminar la categoría «{$category->name}» porque tiene productos. Muévelos a otra categoría o desactívalos.",
            ]);
        }

        $category->delete();

        return to_route('categories.index');
    }
}
