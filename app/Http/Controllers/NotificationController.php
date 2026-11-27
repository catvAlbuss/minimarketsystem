<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Campana de la barra superior: abrir una notificación la marca como leída y lleva a lo que avisa;
 * "Marcar todas" limpia el contador. Solo las del usuario autenticado.
 */
class NotificationController extends Controller
{
    /** Adónde lleva cada tipo de aviso. */
    public static function urlFor(DatabaseNotification $notification): string
    {
        return match (class_basename($notification->type)) {
            'StorefrontSalePending' => '/sales/history?status=pending_activation',
            default => '/dashboard',
        };
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $found = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $found->markAsRead();

        return redirect(self::urlFor($found));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }
}
