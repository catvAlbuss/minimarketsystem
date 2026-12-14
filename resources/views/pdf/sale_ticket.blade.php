<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ticket de Venta</title>
    <style>
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 12px;
            color: #333;
            margin: 0;
            padding: 20px;
        }
        .ticket-header {
            text-align: center;
            margin-bottom: 20px;
        }
        .ticket-header h1 {
            font-size: 18px;
            margin: 0;
            text-transform: uppercase;
        }
        .ticket-header p {
            margin: 2px 0;
        }
        .document-type {
            font-weight: bold;
            font-size: 14px;
            text-transform: uppercase;
            margin: 10px 0;
            text-align: center;
            border-top: 1px dashed #ccc;
            border-bottom: 1px dashed #ccc;
            padding: 5px 0;
        }
        .info-section {
            margin-bottom: 15px;
        }
        .info-section p {
            margin: 2px 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        th, td {
            text-align: left;
            padding: 5px;
            border-bottom: 1px dashed #ccc;
        }
        th {
            font-weight: bold;
            text-transform: uppercase;
            font-size: 10px;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .totals {
            width: 100%;
            margin-top: 10px;
        }
        .totals td {
            border-bottom: none;
            padding: 2px 5px;
        }
        .totals .total-row {
            font-weight: bold;
            font-size: 14px;
        }
        .footer {
            text-align: center;
            margin-top: 30px;
            font-size: 10px;
            color: #777;
        }
    </style>
</head>
<body>

    <div class="ticket-header">
        <h1>{{ $storeName }}</h1>
        @if ($sale->branch)
            <p>{{ $sale->branch->name }}</p>
            <p>{{ $sale->branch->address }}</p>
        @endif
    </div>

    <div class="document-type">
        {{ $sale->voucher === 'invoice' ? 'Factura' : 'Ticket' }}
        <br>
        {{ $sale->voucher_number }}
    </div>

    <div class="info-section">
        <p><strong>Fecha:</strong> {{ $sale->date_time ?? $sale->created_at->format('d/m/Y H:i') }}</p>
        <p><strong>Cliente:</strong> {{ $sale->customer->name }} {{ $sale->customer->last_name }}</p>
        <p><strong>Doc:</strong> {{ $sale->customer->dni }}</p>
        <p><strong>Vendedor:</strong> {{ $sale->user->name ?? 'Caja' }}</p>
        <p><strong>Método de pago:</strong> {{ collect($sale->paymentParts())->map(fn ($part) => $part['label'].' S/ '.number_format($part['amount'], 2))->implode(' + ') }}</p>
    </div>

    <table>
        <thead>
            <tr>
                <th>Cant</th>
                <th>Descripción</th>
                <th class="text-right">P. Unit</th>
                <th class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($sale->saleDetails as $detail)
            <tr>
                <td class="text-center">{{ $detail->soldQuantity() }}</td>
                <td>{{ $detail->displayName() }}</td>
                <td class="text-right">S/ {{ number_format($detail->sub_total / max(1, $detail->soldQuantity()), 2) }}</td>
                <td class="text-right">S/ {{ number_format($detail->sub_total, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        @php
            // El total registrado es lo cobrado (IGV incluido). Antes el ticket recalculaba el total
            // sumando el IGV encima de los subtotales y podía no coincidir con lo cobrado.
            $total = (float) $sale->total;
            $breakdown = \App\Support\Pricing::breakdown($total);
        @endphp
        @if (config('tickets.show_igv'))
        <tr>
            <td colspan="3" class="text-right">Op. gravada:</td>
            <td class="text-right" width="80">S/ {{ number_format($breakdown['base'], 2) }}</td>
        </tr>
        <tr>
            <td colspan="3" class="text-right">IGV (18%):</td>
            <td class="text-right">S/ {{ number_format($breakdown['igv'], 2) }}</td>
        </tr>
        @endif
        @if ((float) $sale->delivery_fee > 0)
            <tr>
                <td colspan="3" class="text-right">Incluye delivery:</td>
                <td class="text-right">S/ {{ number_format($sale->delivery_fee, 2) }}</td>
            </tr>
        @endif
        <tr class="total-row">
            <td colspan="3" class="text-right">TOTAL:</td>
            <td class="text-right">S/ {{ number_format($total, 2) }}</td>
        </tr>
    </table>

    <div class="footer">
        <p>¡Gracias por su compra!</p>
        <p>Conserve este ticket para cualquier reclamo.</p>
    </div>

</body>
</html>
