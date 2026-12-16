<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Services\NotificationService;
use App\Services\TwoFactorService;

class PortalSettingsController extends Controller
{
    /**
     * Vista de configuración del cliente (perfil, contraseña, 2FA y notificaciones).
     */
    public function configuracion()
    {
        $user = auth()->user();

        $totpSecret = $user->two_factor_secret ?: TwoFactorService::generateSecretKey();
        $isTwoFactorActive = $user->hasTwoFactorEnabled();
        $qrCodeUrl = TwoFactorService::getQrCodeUrl($user->email, $totpSecret);
        $otpauthUri = TwoFactorService::getOtpAuthUri($user->email, $totpSecret);

        return view('portal.configuracion', compact('user', 'totpSecret', 'isTwoFactorActive', 'qrCodeUrl', 'otpauthUri'));
    }

    /**
     * Actualización de datos de perfil corporativo.
     */
    public function updatePerfil(UpdateProfileRequest $request)
    {
        $user = auth()->user();

        $user->update([
            'name' => $request->name,
            'email' => $request->email,
        ]);

        return redirect()->route('portal.configuracion')->with('success', 'Perfil corporativo actualizado correctamente.');
    }

    /**
     * Actualización de contraseña de acceso al portal.
     */
    public function updatePassword(UpdatePasswordRequest $request)
    {
        $user = auth()->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'La contraseña actual ingresada es incorrecta.']);
        }

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        NotificationService::notifySecurityAlert(
            $user,
            'Cambio de Contraseña',
            'Tu contraseña de acceso al portal fue actualizada exitosamente.',
            $request->ip(),
            $request->userAgent()
        );

        return redirect()->route('portal.configuracion')->with('success', 'Contraseña actualizada con éxito.');
    }

    /**
     * Activación o desactivación de 2FA para cliente.
     */
    public function updateTwoFactor(Request $request)
    {
        $user = auth()->user();
        $enabled = $request->has('two_factor_enabled');

        if ($enabled) {
            $secret = $request->input('two_factor_secret') ?: ($user->two_factor_secret ?: TwoFactorService::generateSecretKey());

            if (!$user->hasTwoFactorEnabled()) {
                $cleanCode = preg_replace('/\s+/', '', (string) $request->input('two_factor_code', ''));
                if (!TwoFactorService::verifyCode($secret, $cleanCode)) {
                    return redirect()->route('portal.configuracion')->withErrors([
                        'two_factor_code' => 'Ingresa el código TOTP de 6 dígitos generado por tu app autenticadora para confirmar y activar 2FA.',
                    ]);
                }
            }

            $user->two_factor_secret = $secret;
            $user->two_factor_confirmed_at = now();
            $user->save();

            NotificationService::notifySecurityAlert(
                $user,
                'Activación de 2FA',
                'La autenticación en dos pasos (2FA) ha sido activada y vinculada en tu cuenta corporativa.',
                $request->ip(),
                $request->userAgent()
            );

            return redirect()->route('portal.configuracion')->with('success', 'Autenticación en dos pasos (2FA) activada y guardada correctamente.');
        }

        $user->two_factor_confirmed_at = null;
        $user->save();

        NotificationService::notifySecurityAlert(
            $user,
            'Desactivación de 2FA',
            'La autenticación en dos pasos (2FA) ha sido desactivada en tu cuenta corporativa.',
            $request->ip(),
            $request->userAgent()
        );

        return redirect()->route('portal.configuracion')->with('success', 'Autenticación en dos pasos (2FA) desactivada con éxito.');
    }

    /**
     * Guardar preferencias de notificaciones del cliente.
     */
    public function updateNotificaciones(Request $request)
    {
        $user = auth()->user();
        $user->notification_preferences = [
            'notif_milestones' => $request->has('notif_milestones') ? 1 : 0,
            'notif_deployments' => $request->has('notif_deployments') ? 1 : 0,
            'notif_security' => $request->has('notif_security') ? 1 : 0,
            'notif_weekly_digest' => $request->has('notif_weekly_digest') ? 1 : 0,
        ];
        $user->save();

        return redirect()->route('portal.configuracion')->with('success', 'Preferencias de notificaciones guardadas exitosamente.');
    }

    public function updatePreferencias(Request $request)
    {
        return redirect()->route('portal.configuracion')->with('success', 'Preferencias guardadas con éxito.');
    }
}
