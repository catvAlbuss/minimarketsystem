<?php

namespace App\Http\Controllers;

use App\Branding\Branding;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Tenancy\TenantContext;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Seguimiento del pedido online sin cuenta: quien tiene el enlace (llegó por correo o se mostró al
 * comprar) ve el estado, lo que pidió y cómo contactar a la tienda. Solo dentro de su minimarket (RLS):
 * el mismo token en otra tienda no existe. No muestra datos de pago ni documentos.
 */
class OrderTrackingController extends Controller
{
    public const STEPS = [
        'pending_activation' => 'Recibido',
        'processing' => 'Preparando',
        'shipped' => 'Enviado',
        'in_transit' => 'En camino',
        'delivered' => 'Entregado',
        'completed' => 'Entregado',
    ];

    public function show(string $token, TenantContext $context): Response
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1, 404);
        $sale = Sale::query()->where('tracking_token', $token)
            ->with(['saleDetails' => fn ($q) => $q->select('id', 'id_sales', 'id_products', 'quantity', 'sub_total', 'product_name', 'presentation_name', 'presentation_units'), 'branch:id,name,address,opening_time,closing_time'])
            ->firstOrFail();
        $tenant = $context->getOrFail();

        return Inertia::render('storefront/OrderTracking', [
            'order' => [
                'code' => $sale->voucher_number,
                'status' => $sale->status,
                'status_label' => self::STEPS[$sale->status] ?? ($sale->status === 'rejected' ? 'Rechazado' : ($sale->status === 'expired' ? 'Vencido' : $sale->status)),
                'delivery_type' => $sale->delivery_type ?? 'store',
                'created_at' => $sale->created_at,
                'paid' => $sale->paid_at !== null,
                'total' => (float) $sale->total,
                'delivery_fee' => (float) $sale->delivery_fee,
                'contact_name' => $sale->contact_name,
                'items' => $sale->saleDetails->map(fn (SaleDetail $line) => [
                    // «Agua San Carlos · Paquete x20», 2 (paquetes), no 40 unidades.
                    'name' => $line->displayName(),
                    'quantity' => $line->soldQuantity(),
                    'sub_total' => (float) $line->sub_total,
                ])->values(),
                'branch' => $sale->branch?->only(['name', 'address', 'opening_time', 'closing_time']),
            ],
            'store' => ['name' => $tenant->name, 'whatsapp' => Branding::of($tenant)->toArray()['whatsapp']],
        ]);
    }
}
