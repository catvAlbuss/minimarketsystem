<x-mail::message>
# ¡Gracias por tu pedido, {{ $sale->contact_name ?? 'cliente' }}!

Recibimos tu pedido **{{ $sale->voucher_number }}** en **{{ $storeName }}**. La tienda lo revisa y te avisa por este medio o por WhatsApp.

<x-mail::table>
| Producto | Cant. | Subtotal |
|:--|:-:|--:|
@foreach ($sale->saleDetails as $line)
| {{ $line->product_name ?? 'Producto' }} | {{ $line->quantity }} | S/ {{ number_format((float) $line->sub_total, 2) }} |
@endforeach
@if ((float) $sale->delivery_fee > 0)
| Delivery | | S/ {{ number_format((float) $sale->delivery_fee, 2) }} |
@endif
| **Total** | | **S/ {{ number_format((float) $sale->total, 2) }}** |
</x-mail::table>

@if ($sale->branch)
{{ ($sale->delivery_type ?? 'store') === 'delivery' ? 'Te lo enviamos desde' : 'Lo recoges en' }} **{{ $sale->branch->name }}**, {{ $sale->branch->address }}.
@endif

<x-mail::button :url="$trackingUrl">
Ver el estado de mi pedido
</x-mail::button>

Gracias por comprar en {{ $storeName }}.
</x-mail::message>
