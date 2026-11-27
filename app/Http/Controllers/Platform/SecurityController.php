<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PragmaRX\Google2FA\Google2FA;

/** Activación del segundo factor (TOTP) del administrador de plataforma. */
class SecurityController extends Controller
{
    private const SETUP_SECRET = 'platform.2fa.setup_secret';

    public function show(Request $request, Google2FA $google2fa): Response
    {
        $admin = $request->user('platform');
        $qr = null;
        $secret = null;

        if (! $admin->hasTwoFactor()) {
            // El secreto vive en la sesión hasta que se confirma con un código: no se guarda a medias.
            $secret = $request->session()->get(self::SETUP_SECRET) ?? tap($google2fa->generateSecretKey(32), fn ($s) => $request->session()->put(self::SETUP_SECRET, $s));
            $otpauth = $google2fa->getQRCodeUrl('Hyper Plataforma', $admin->email, $secret);
            $qr = (new Writer(new ImageRenderer(new RendererStyle(192), new SvgImageBackEnd)))->writeString($otpauth);
        }

        return Inertia::render('platform/Security', [
            'enabled' => $admin->hasTwoFactor(),
            'required' => (bool) config('tenancy.platform_require_2fa'),
            'qrSvg' => $qr,
            'secret' => $secret,
        ]);
    }

    public function enable(Request $request, Google2FA $google2fa): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'digits:6']])['code'];
        $secret = $request->session()->get(self::SETUP_SECRET);

        if ($secret === null || ! $google2fa->verifyKey($secret, $code, 1)) {
            throw ValidationException::withMessages(['code' => 'El código no coincide. Revisa la hora de tu teléfono y vuelve a intentarlo.']);
        }

        $admin = $request->user('platform');
        $admin->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
        $request->session()->forget(self::SETUP_SECRET);
        PlatformAuditLog::record($admin, '2fa.enabled');

        return to_route('platform.dashboard')->with('success', 'Verificación en dos pasos activada.');
    }
}
