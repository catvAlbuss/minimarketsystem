<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Bienvenida al dueño de un minimarket recién registrado. */
class TenantWelcome extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $tenantName,
        public readonly string $loginUrl,
        public readonly CarbonInterface $trialEndsAt,
    ) {
        $this->onQueue('mail');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Tu tienda «{$this->tenantName}» ya está lista")
            ->greeting('¡Bienvenido a Hyper!')
            ->line("Creamos tu tienda «{$this->tenantName}». Tu prueba gratuita dura hasta el {$this->trialEndsAt->format('d/m/Y')}.")
            ->line('Primeros pasos: registra tus productos (puedes escanear su código de barras), invita a tu equipo y comparte el enlace de tu tienda online.')
            ->action('Entrar a mi tienda', $this->loginUrl)
            ->line('Si no creaste esta cuenta, ignora este correo.');
    }
}
