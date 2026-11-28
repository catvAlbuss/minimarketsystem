<?php

namespace App\Http\Controllers;

use App\Documents\DocumentLookup;
use App\Documents\LookupUnavailable;
use App\Documents\Ruc;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
     * Busca un cliente por DNI (8 dígitos) o RUC (11) para la caja: primero en la base; si no está, el RUC
     * sale del padrón de SUNAT y el DNI de json.pe (docs/11 §3), y se registra. Es POST con CSRF porque
     * crea registros (S-M8). Un RUC trae su estado en SUNAT para avisar antes de facturar.
     */
    public function lookup(Request $request, DocumentLookup $lookup): JsonResponse
    {
        $document = $request->validate([
            'document' => ['required', 'string', 'regex:/^(\d{8}|\d{11})$/', function (string $attribute, string $value, \Closure $fail): void {
                if (strlen($value) === 11 && ! Ruc::isValid($value)) {
                    $fail('Ese RUC no es válido: revisa los 11 dígitos.');
                }
            }],
        ], [
            'document.regex' => 'Escribe un DNI de 8 dígitos o un RUC de 11.',
        ])['document'];

        $isRuc = strlen($document) === 11;
        $fields = ['id', 'dni', 'document_type', 'name', 'last_name', 'address'];

        try {
            $company = $isRuc ? $lookup->company($document) : null;
            $customer = Customer::query()->where('dni', $document)->first($fields);
            if ($customer !== null) {
                return response()->json(['success' => true, ...$customer->toArray(), 'sunat' => $company?->toArray()]);
            }

            $person = $isRuc ? null : $lookup->person($document);
        } catch (LookupUnavailable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage().' Registra al cliente manualmente.']);
        }

        if ($company === null && $person === null) {
            return response()->json(['success' => false, 'message' => 'No se encontró el documento. Verifica el número o registra al cliente manualmente.']);
        }

        $customer = Customer::query()->createOrFirst(['dni' => $document], [
            'document_type' => $isRuc ? 'ruc' : 'dni',
            'name' => $company !== null ? $company->name : ($person->names ?: $document),
            'last_name' => $company !== null ? '-' : ($person->lastNames ?: '-'),
            'birthday' => '2000-01-01',
            // Dominio no enrutable: antes era "@cliente.com", un dominio real que recibiría esos correos.
            'email' => "{$document}@cliente.local",
            'phone' => '000000000',
            'address' => mb_substr($company?->address ?? 'S/N', 0, 255),
            'score' => 0,
            'state' => 'active',
        ]);

        return response()->json(['success' => true, ...$customer->only($fields), 'sunat' => $company?->toArray()]);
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
