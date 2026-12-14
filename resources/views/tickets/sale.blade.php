@php
    /** @var \App\Models\Sale $sale */
    $breakdown = \App\Support\Pricing::breakdown((float) $sale->total);
    $payments = $sale->paymentParts();
    $width = ($paper ?? '80') === '58' ? '58mm' : '80mm';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ticket {{ $sale->voucher_number }}</title>
    <style>
        /* Ticket para ticketera térmica (80 o 58 mm): negro puro, sin fondos, letra legible. */
        @page { size: {{ $width }} auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f4f6; font-family: 'Courier New', ui-monospace, monospace; color: #000; }
        .ticket { width: {{ $width }}; margin: 16px auto; padding: 4mm 3mm 6mm; background: #fff; font-size: 12px; line-height: 1.35; }
        .center { text-align: center; }
        .logo { max-width: 40mm; max-height: 18mm; display: block; margin: 0 auto 2mm; }
        .name { font-size: 15px; font-weight: 700; text-transform: uppercase; }
        .muted { font-size: 11px; }
        hr { border: 0; border-top: 1px dashed #000; margin: 2.5mm 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 0.4mm 0; }
        .num { text-align: right; white-space: nowrap; }
        .total td { font-size: 15px; font-weight: 700; padding-top: 1mm; }
        .thanks { margin-top: 3mm; font-weight: 700; }
        @media print {
            body { background: #fff; }
            .ticket { margin: 0; }
            .no-print { display: none !important; }
        }
        .no-print { width: {{ $width }}; margin: 0 auto; display: flex; gap: 8px; font-family: system-ui, sans-serif; }
        .no-print button { flex: 1; min-height: 44px; border: 0; border-radius: 8px; background: #111827; color: #fff; font-size: 15px; font-weight: 600; cursor: pointer; }
    </style>
</head>
<body>
    <div class="ticket">
        <div class="center">
            @if ($logoUrl ?? null)
                <img class="logo" src="{{ $logoUrl }}" alt="">
            @endif
            <div class="name">{{ $storeName }}</div>
            @if ($sale->branch)
                <div class="muted">{{ $sale->branch->name }}</div>
                <div class="muted">{{ $sale->branch->address }}</div>
            @endif
        </div>
        <hr>
        <table>
            <tr><td>{{ $sale->voucher === 'invoice' ? 'FACTURA' : 'TICKET' }}</td><td class="num">{{ $sale->voucher_number }}</td></tr>
            <tr><td>Fecha</td><td class="num">{{ $sale->created_at?->timezone('America/Lima')->format('d/m/Y H:i') }}</td></tr>
            @if ($sale->user)
                <tr><td>Atendió</td><td class="num">{{ trim($sale->user->name.' '.$sale->user->lastname) }}</td></tr>
            @endif
            @if ($sale->customer && $sale->customer->email !== \App\Models\Customer::GUEST_EMAIL)
                <tr><td>Cliente</td><td class="num">{{ trim($sale->customer->name.' '.$sale->customer->last_name) }}</td></tr>
                <tr><td>{{ strlen((string) $sale->customer->dni) === 11 ? 'RUC' : 'DNI' }}</td><td class="num">{{ $sale->customer->dni }}</td></tr>
            @endif
        </table>
        <hr>
        <table>
            @foreach ($sale->saleDetails as $line)
                <tr><td colspan="2">{{ $line->displayName() }}</td></tr>
                <tr>
                    <td class="muted">{{ $line->soldQuantity() }} x S/ {{ number_format($line->sub_total / max(1, $line->soldQuantity()), 2) }}</td>
                    <td class="num">S/ {{ number_format((float) $line->sub_total, 2) }}</td>
                </tr>
            @endforeach
        </table>
        <hr>
        <table>
            @if ((float) $sale->delivery_fee > 0)
                <tr><td>Delivery</td><td class="num">S/ {{ number_format((float) $sale->delivery_fee, 2) }}</td></tr>
            @endif
            @if (config('tickets.show_igv'))
            <tr><td>Op. gravada</td><td class="num">S/ {{ number_format($breakdown['base'], 2) }}</td></tr>
            <tr><td>IGV 18 %</td><td class="num">S/ {{ number_format($breakdown['igv'], 2) }}</td></tr>
            @endif
            <tr class="total"><td>TOTAL</td><td class="num">S/ {{ number_format((float) $sale->total, 2) }}</td></tr>
            @if (count($payments) > 1)
                @foreach ($payments as $payment)
                    <tr><td>Pago con {{ $payment['label'] }}</td><td class="num">S/ {{ number_format($payment['amount'], 2) }}</td></tr>
                @endforeach
            @else
                <tr><td>Pago</td><td class="num">{{ $payments[0]['label'] }}</td></tr>
            @endif
        </table>
        <hr>
        <div class="center muted">Este ticket no es un comprobante electrónico.</div>
        <div class="center thanks">¡Gracias por tu compra!</div>
    </div>

    @unless ($forEmail ?? false)
        <div class="no-print">
            <button type="button" onclick="window.print()">Imprimir</button>
            <button type="button" onclick="window.close()">Cerrar</button>
        </div>
    @endunless
    @if ($autoPrint ?? false)
        <script>
            // Imprime al abrir y cierra la ventana al terminar (con Chrome --kiosk-printing no pide confirmación).
            window.addEventListener('load', () => setTimeout(() => window.print(), 150));
            // En la caja se imprime dentro de un marco oculto: ahí no hay ventana que cerrar.
            if (window.self === window.top) {
                window.addEventListener('afterprint', () => setTimeout(() => window.close(), 300));
            }
        </script>
    @endif
</body>
</html>
