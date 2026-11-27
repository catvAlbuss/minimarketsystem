<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Http\Controllers\Controller;
use GuzzleHttp\Promise\Create;
use Illuminate\Container\Attributes\Log;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Http;

class CustomerController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {

        $customer = Customer::all();
        return Inertia::render('customers/index', [
            'customers' => $customer,
        ]);
        $customer = Customer::all();
        //inertia
        //json
        // return response()->json($categories);
        return Inertia::render('customers/index', [
            'customers' => $customer,
        ]);
    }

    /**
     * Search for customer by DNI/RUC
     */
    public function search(Request $request)
    {
        $document = $request->query('document');

        if (!$document) {
            return response()->json(['success' => false, 'message' => 'Documento requerido']);
        }

        // 1. Buscamos en DB local primero (DNI o RUC guardado en campo dni)
        $customer = Customer::where('dni', $document)->first();

        if ($customer) {
            return response()->json(array_merge(['success' => true], $customer->toArray()));
        }

        // 2. Si no existe en DB, llamamos a API Perú
        $token = config('services.apis_peru.token');

        if (!$token) {
            return response()->json(['success' => false, 'message' => 'Token de API Perú no configurado. Permitiendo registro manual.']);
        }

        $isRuc = strlen($document) === 11;
        $endpoint = $isRuc ? "https://dniruc.apisperu.com/api/v1/ruc/{$document}?token={$token}" : "https://dniruc.apisperu.com/api/v1/dni/{$document}?token={$token}";

        try {
            $response = Http::get($endpoint);

            if ($response->successful() && $response->json('success') !== false) {
                $data = $response->json();

                // Extraer nombre según si es DNI o RUC
                $name = $isRuc ? $data['razonSocial'] : $data['nombres'];
                $lastName = $isRuc ? '-' : ($data['apellidoPaterno'] . ' ' . $data['apellidoMaterno']);
                $address = $isRuc ? ($data['direccion'] ?? 'S/N') : 'S/N';

                // 3. Crear el cliente automáticamente en la BD
                $newCustomer = Customer::create([
                    'dni' => $document,
                    'name' => $name,
                    'last_name' => $lastName,
                    'birthday' => now(), // Default
                    'email' => $document . '@cliente.com', // Default
                    'phone' => '000000000', // Default
                    'address' => $address,
                    'score' => 0,
                    'state' => 'active',
                ]);

                return response()->json(array_merge(['success' => true], $newCustomer->toArray()));
            }

            return response()->json(['success' => false, 'message' => 'No se encontró el documento en API Perú. Verifique el número e intente de nuevo o regístrelo manualmente.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Error al conectar con API Perú. Puede registrar el cliente manualmente.']);
        }
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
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
     * Display the specified resource.
     */
    public function show(Customer $customer)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Customer $customer)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, String $customerid)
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

        // public function update(Request $request, Customer $customer)
        // {
        // 
    }

    /**
     * Remove the specified resource from storage.
     */

    public function destroy(Request $request, String $customerid)
    {
        $customer = Customer::query()->findOrFail($customerid);

        $customer->delete();
        return to_route('customers.index');

        // public function destroy(Customer $customer)
        // {
        //     //

    }
}
