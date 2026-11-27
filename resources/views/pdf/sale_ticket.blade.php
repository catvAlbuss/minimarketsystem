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
        <h1>Minimarket System</h1>
        <p>RUC: 20123456789</p>
        <p>Av. Principal 123, Ciudad</p>
        <p>Tel: 01-2345678</p>
    </div>

    <div class="document-type">
        {{ $sale->voucher === 'invoice' ? 'Factura Electrónica' : 'Boleta de Venta Electrónica' }}
        <br>
        {{ $sale->voucher_number }}
    </div>

    <div class="info-section">
        <p><strong>Fecha:</strong> {{ $sale->date_time ?? $sale->created_at->format('d/m/Y H:i') }}</p>
        <p><strong>Cliente:</strong> {{ $sale->customer->name }} {{ $sale->customer->last_name }}</p>
        <p><strong>Doc:</strong> {{ $sale->customer->dni }}</p>
        <p><strong>Vendedor:</strong> {{ $sale->user->name ?? 'Caja' }}</p>
        <p><strong>Método de pago:</strong> {{ strtoupper($sale->payment_method) }}</p>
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
                <td class="text-center">{{ $detail->quantity }}</td>
                <td>{{ $detail->product->name }}</td>
                <td class="text-right">S/ {{ number_format($detail->sub_total / $detail->quantity, 2) }}</td>
                <td class="text-right">S/ {{ number_format($detail->sub_total, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        @php
            $subtotal = collect($sale->saleDetails)->sum('sub_total');
            $igvAmount = $sale->igv > 0 ? $subtotal * $sale->igv : 0;
            $grandTotal = $subtotal + $igvAmount;
        @endphp
        <tr>
            <td colspan="3" class="text-right">Subtotal:</td>
            <td class="text-right" width="80">S/ {{ number_format($subtotal, 2) }}</td>
        </tr>
        <tr>
            <td colspan="3" class="text-right">IGV ({{ $sale->igv * 100 }}%):</td>
            <td class="text-right">S/ {{ number_format($igvAmount, 2) }}</td>
        </tr>
        <tr class="total-row">
            <td colspan="3" class="text-right">TOTAL:</td>
            <td class="text-right">S/ {{ number_format($grandTotal, 2) }}</td>
        </tr>
    </table>

    <div class="footer">
        <p>¡Gracias por su compra!</p>
        <p>Conserve este ticket para cualquier reclamo.</p>
    </div>

</body>
</html>
