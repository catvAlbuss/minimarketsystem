<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PragmaRX\Google2FA\Google2FA;

/**
 * Inicio de sesión del panel de plataforma (guard "platform", solo en admin.*), con segundo factor
 * (TOTP) para los administradores que lo activaron.
 */
class AuthController extends Controller
{
    private const PENDING_2FA = 'platform.2fa.pending';

    public function create(): Response
    {
        return Inertia::render('platform/Login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $guard = Auth::guard('platform');
        if (! $guard->validate([...$credentials, 'is_active' => true])) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        /** @var PlatformUser $admin */
        $admin = PlatformUser::query()->where('email', $credentials['email'])->firstOrFail();

        // Con 2FA: la contraseña sola no inicia sesión; falta el código de la app autenticadora.
        if ($admin->hasTwoFactor()) {
            $request->session()->put(self::PENDING_2FA, ['id' => $admin->id, 'remember' => $request->boolean('remember')]);

            return to_route('platform.two-factor');
        }

        $guard->login($admin, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('platform.dashboard'));
    }

    public function twoFactor(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has(self::PENDING_2FA)) {
            return to_route('platform.login');
        }

        return Inertia::render('platform/TwoFactorChallenge');
    }

    public function verifyTwoFactor(Request $request, Google2FA $google2fa): RedirectResponse
    {
        $pending = $request->session()->get(self::PENDING_2FA);
        abort_if($pending === null, 403);

        $code = $request->validate(['code' => ['required', 'digits:6']])['code'];
        $admin = PlatformUser::query()->where('is_active', true)->findOrFail($pending['id']);

        // Código válido y no reutilizado (un código interceptado no sirve dos veces).
        $replayKey = "platform:2fa:used:{$admin->id}:{$code}";
        if (Cache::has($replayKey) || ! $google2fa->verifyKey($admin->two_factor_secret, $code, 1)) {
            throw ValidationException::withMessages(['code' => 'El código no es válido o ya se usó.']);
        }
        Cache::put($replayKey, true, now()->addMinutes(3));

        $request->session()->forget(self::PENDING_2FA);
        Auth::guard('platform')->login($admin, $pending['remember']);
        $request->session()->regenerate();

        return redirect()->intended(route('platform.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('platform')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('platform.login');
    }
}
