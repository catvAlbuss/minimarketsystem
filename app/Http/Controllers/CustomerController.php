<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;

class CustomerController extends Controller
{
    /** Clientes por página del listado. */
    public const PER_PAGE = 50;

    /**
     * Listado de clientes paginado por cursor y con búsqueda en el servidor: antes enviaba todos los
     * clientes con todas sus columnas (con 100 000 clientes, decenas de MB por carga). Los indicadores
     * se cuentan en la base, no en el navegador.
     */
    public function index(Request $request)
    {
        $search = $request->string('search')->trim()->limit(100, '')->toString();

        $customers = Customer::query()
            ->select(['id', 'dni', 'name', 'last_name', 'birthday', 'email', 'phone', 'address', 'score', 'state'])
            ->when($search !== '', fn ($q) => $q->search($search))
            ->orderByDesc('id')
            ->cursorPaginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('customers/index', [
            'customers' => $customers,
            'stats' => [
                'total' => Customer::query()->count(),
                'active' => Customer::query()->where('state', 'active')->count(),
                'birthdays_this_month' => Customer::query()->whereRaw('extract(month from birthday) = ?', [now()->month])->count(),
            ],
            'filters' => ['search' => $search],
        ]);
    }

    /**
     * Busca un cliente por DNI (8 dígitos) o RUC (11) para la caja: primero en la base, si no en la API
     * de consultas, y lo registra. Es POST con CSRF porque crea registros: antes un GET sin validar
     * podía crearlos desde otra página y un RUC rompía la columna de 8 caracteres (S-M8).
     */
    public function lookup(Request $request): JsonResponse
    {
        $document = $request->validate([
            'document' => ['required', 'string', 'regex:/^(\d{8}|\d{11})$/'],
        ], [
            'document.regex' => 'Escribe un DNI de 8 dígitos o un RUC de 11.',
        ])['document'];

        $fields = ['id', 'dni', 'document_type', 'name', 'last_name', 'address'];

        $customer = Customer::query()->where('dni', $document)->first($fields);
        if ($customer !== null) {
            return response()->json(['success' => true, ...$customer->toArray()]);
        }

        $token = config('services.apis_peru.token');
        if (! $token) {
            return response()->json(['success' => false, 'message' => 'La consulta de DNI/RUC no está configurada. Registra al cliente manualmente.']);
        }

        $isRuc = strlen($document) === 11;

        try {
            $response = Http::timeout(5)->connectTimeout(3)
                ->get('https://dniruc.apisperu.com/api/v1/'.($isRuc ? 'ruc' : 'dni')."/{$document}", ['token' => $token]);
        } catch (ConnectionException) {
            return response()->json(['success' => false, 'message' => 'La consulta de DNI/RUC no responde. Registra al cliente manualmente.']);
        }

        if (! $response->successful() || $response->json('success') === false) {
            return response()->json(['success' => false, 'message' => 'No se encontró el documento. Verifica el número o registra al cliente manualmente.']);
        }

        $data = $response->json();
        $customer = Customer::query()->createOrFirst(['dni' => $document], [
            'document_type' => $isRuc ? 'ruc' : 'dni',
            'name' => $isRuc ? ($data['razonSocial'] ?? $document) : ($data['nombres'] ?? $document),
            'last_name' => $isRuc ? '-' : trim(($data['apellidoPaterno'] ?? '').' '.($data['apellidoMaterno'] ?? '')),
            'birthday' => '2000-01-01',
            // Dominio no enrutable: antes era "@cliente.com", un dominio real que recibiría esos correos.
            'email' => "{$document}@cliente.local",
            'phone' => '000000000',
            'address' => $isRuc ? ($data['direccion'] ?? 'S/N') : 'S/N',
            'score' => 0,
            'state' => 'active',
        ]);

        return response()->json(['success' => true, ...$customer->only($fields)]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        // Log:
        // info($request);

        $validatedData = $request->validate([
            'dni' => 'required|regex:/^\d{8}$/|unique:customers,dni',
            'name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'birthday' => 'required|date',
            'email' => 'required|email|max:255|unique:customers,email',
            'phone' => 'required|string|max:9',
            'address' => 'required|string|max:255',
            'score' => 'required|integer|min:0',
            'state' => 'required|in:active,inactive',
        ]);

        $customer = Customer::create([
            'dni' => $validatedData['dni'],
            'name' => $validatedData['name'],
            'last_name' => $validatedData['last_name'],
            'birthday' => $validatedData['birthday'],
            'email' => $validatedData['email'],
            'phone' => $validatedData['phone'],
            'address' => $validatedData['address'],
            'score' => $validatedData['score'],
            'state' => $validatedData['state'],
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'customer' => $customer]);
        }

        return to_route('customers.index');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $customerid)
    {

        $customer = Customer::query()->findOrFail($customerid);

        $validatedData = $request->validate([
            // 'dni' => 'required|regex:/^\d{8}$/|unique:customers,dni',
            'name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'birthday' => 'required|date',
            // 'email' => 'required|email|max:255|unique:customers,email',
            'phone' => 'required|string|max:9',
            'address' => 'required|string|max:255',
            'score' => 'required|integer|min:0',
            'state' => 'required|in:active,inactive',
        ]);

        $payload = [
            // 'dni' => $validatedData['dni'],
            'name' => $validatedData['name'],
            'last_name' => $validatedData['last_name'],
            'birthday' => $validatedData['birthday'],
            // 'email' => $validatedData['email'],
            'phone' => $validatedData['phone'],
            'address' => $validatedData['address'],
            'score' => $validatedData['score'],
            'state' => $validatedData['state'],
        ];

        $customer->update($payload);

        return to_route('customers.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $customerid)
    {
        $customer = Customer::query()->findOrFail($customerid);

        $customer->delete();

        return to_route('customers.index');
    }
}
