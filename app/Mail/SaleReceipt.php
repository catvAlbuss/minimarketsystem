<?php

namespace App\Mail;

use App\Branding\Branding;
use App\Models\Sale;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Ticket de una venta por correo (opcional, a pedido del cliente en la caja). Es el mismo ticket que
 * se imprime; se envía por la cola "mail" con el minimarket restaurado por el worker.
 */
class SaleReceipt extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public Sale $sale, public Tenant $tenant)
    {
        $this->onQueue('mail');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Tu ticket de {$this->tenant->name} · {$this->sale->voucher_number}");
    }

    public function content(): Content
    {
        $this->sale->loadMissing(['saleDetails.product', 'customer', 'user:id,name,lastname', 'branch']);

        return new Content(view: 'tickets.sale', with: [
            'sale' => $this->sale,
            'storeName' => $this->tenant->name,
            'logoUrl' => Branding::of($this->tenant)->toArray()['logo_url'],
            'forEmail' => true,
        ]);
    }
}
