<?php

namespace App\Mail;

use App\Models\Sale;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Confirmación de un pedido online con su enlace de seguimiento (si el cliente dejó su correo). */
class OrderPlaced extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public Sale $sale, public Tenant $tenant, public string $trackingUrl)
    {
        $this->onQueue('mail');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Recibimos tu pedido {$this->sale->voucher_number} · {$this->tenant->name}");
    }

    public function content(): Content
    {
        $this->sale->loadMissing(['saleDetails', 'branch']);

        return new Content(markdown: 'mail.order-placed', with: [
            'sale' => $this->sale,
            'storeName' => $this->tenant->name,
            'trackingUrl' => $this->trackingUrl,
        ]);
    }
}
