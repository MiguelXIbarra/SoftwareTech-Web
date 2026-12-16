<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\TwoFactorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;
    private const LOCKOUT_SECONDS = 900; // 15 minutos

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ], [
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'password.required' => 'La contraseña es obligatoria.',
        ]);

        $throttleKey = 'login:' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            return $this->lockoutResponse($request, $throttleKey, 'auth.login', 'email');
        }

        $user = User::where('email', $credentials['email'])->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($throttleKey, self::LOCKOUT_SECONDS);

            if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
                ActivityLog::log(
                    'login_lockout',
                    "Bloqueo temporal de IP ({$request->ip()}) por 15 minutos tras " . self::MAX_ATTEMPTS . " intentos fallidos de acceso ({$credentials['email']}).",
                    null,
                    ['ip' => $request->ip(), 'email' => $credentials['email']]
                );

                if ($user) {
                    NotificationService::notifySecurityAlert(
                        $user,
                        'Bloqueo Anti-Fuerza Bruta',
                        "Se bloquearon temporalmente los intentos de inicio de sesión hacia tu cuenta desde la IP {$request->ip()} tras múltiples fallos.",
                        $request->ip(),
                        $request->userAgent()
                    );
                }

                return $this->lockoutResponse($request, $throttleKey, 'auth.login', 'email');
            }

            return back()->withErrors([
                'email' => 'Las credenciales proporcionadas no coinciden con nuestros registros.',
            ])->onlyInput('email');
        }

        RateLimiter::clear($throttleKey);

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put('login.id', $user->id);
            $request->session()->put('login.remember', $request->filled('remember'));

            return redirect()->route('two-factor.login');
        }

        Auth::login($user, $request->filled('remember'));
        $request->session()->regenerate();

        $this->handleSuccessfulLogin($user, $request, false);

        return redirect()->route($user->role === 'cliente' ? 'portal.dashboard' : 'admin.dashboard');
    }

    public function showTwoFactorForm(Request $request)
    {
        if (!$request->session()->has('login.id')) {
            return redirect()->route('login');
        }

        $userId = $request->session()->get('login.id');
        $user = User::find($userId);

        if (!$user || !$user->hasTwoFactorEnabled()) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge', compact('user'));
    }

    public function verifyTwoFactor(Request $request)
    {
        $request->validate([
            'code' => ['required', 'string'],
        ], [
            'code.required' => 'Debes ingresar el código de verificación de 6 dígitos.',
        ]);

        $userId = $request->session()->get('login.id');
        if (!$userId) {
            return redirect()->route('login');
        }

        $user = User::find($userId);
        if (!$user || !$user->hasTwoFactorEnabled()) {
            return redirect()->route('login');
        }

        $throttleKey = 'two-factor:' . $request->ip() . ':' . $user->id;
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            return $this->lockoutResponse($request, $throttleKey, 'auth.two-factor-challenge', 'code', ['user' => $user]);
        }

        $cleanCode = preg_replace('/\s+/', '', $request->code);

        if (!TwoFactorService::verifyCode($user->two_factor_secret, $cleanCode)) {
            RateLimiter::hit($throttleKey, self::LOCKOUT_SECONDS);

            if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
                ActivityLog::log(
                    'two_factor_lockout',
                    "Bloqueo 2FA de 15 minutos para {$user->email} desde IP {$request->ip()}.",
                    null,
                    ['ip' => $request->ip(), 'user_id' => $user->id]
                );

                return $this->lockoutResponse($request, $throttleKey, 'auth.two-factor-challenge', 'code', ['user' => $user]);
            }

            return back()->withErrors([
                'code' => 'El código de 6 dígitos es incorrecto o ha expirado. Por favor, verifica tu app autenticadora.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        $remember = $request->session()->get('login.remember', false);
        $request->session()->forget(['login.id', 'login.remember']);

        Auth::login($user, $remember);
        $request->session()->regenerate();

        $this->handleSuccessfulLogin($user, $request, true);

        return redirect()->route($user->role === 'cliente' ? 'portal.dashboard' : 'admin.dashboard');
    }

    /**
     * Construye respuesta HTTP 429 con tiempo restante de bloqueo.
     */
    private function lockoutResponse(Request $request, string $throttleKey, string $view, string $errorField, array $viewData = [])
    {
        $seconds = max(1, RateLimiter::availableIn($throttleKey));
        $minutes = (int) ceil($seconds / 60);
        $message = "Demasiados intentos fallidos. Tu IP ha sido bloqueada temporalmente por {$minutes} minuto(s) por seguridad.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'retry_after' => $seconds], 429);
        }

        $errorBag = (new ViewErrorBag())->put('default', new MessageBag([$errorField => $message]));

        return response()->view($view, array_merge($viewData, ['errors' => $errorBag]), 429);
    }

    /**
     * Rastrea IPs conocidas y alerta únicamente cuando el acceso proviene de una IP/ubicación no habitual.
     */
    private function handleSuccessfulLogin(User $user, Request $request, bool $with2FA = false): void
    {
        $currentIp = $request->ip();
        $knownIps = $user->known_ips ?? [];
        $isNewLocation = !in_array($currentIp, $knownIps);

        if ($isNewLocation) {
            $knownIps[] = $currentIp;
            $user->known_ips = array_values(array_unique($knownIps));

            $eventTitle = $with2FA ? 'Nuevo Acceso con 2FA (Ubicación Inusual)' : 'Nuevo Inicio de Sesión Inusual';
            $description = "Se detectó un acceso a tu cuenta desde una dirección IP o dispositivo no habitual ({$currentIp}). Si fuiste tú, puedes ignorar este aviso.";

            NotificationService::notifySecurityAlert($user, $eventTitle, $description, $currentIp, $request->userAgent());
        }

        $user->last_login_ip = $currentIp;
        $user->last_login_at = now();
        $user->saveQuietly();
    }

    public function cancelTwoFactor(Request $request)
    {
        $request->session()->forget(['login.id', 'login.remember']);
        return redirect()->route('login');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
