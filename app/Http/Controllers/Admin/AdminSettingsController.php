<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Http\Requests\UpdatePasswordRequest;
use App\Services\NotificationService;
use App\Services\TwoFactorService;

class AdminSettingsController extends Controller
{
    /**
     * Vista de configuración operativa para miembros del equipo (Admin, Superadmin, Empleado).
     */
    public function index()
    {
        $user = auth()->user();

        $totpSecret = $user->two_factor_secret ?: TwoFactorService::generateSecretKey();
        $isTwoFactorActive = $user->hasTwoFactorEnabled();
        $qrCodeUrl = TwoFactorService::getQrCodeUrl($user->email, $totpSecret);
        $otpauthUri = TwoFactorService::getOtpAuthUri($user->email, $totpSecret);
        $corporation = $user->corporation;

        return view('admin.configuracion', compact('user', 'corporation', 'totpSecret', 'isTwoFactorActive', 'qrCodeUrl', 'otpauthUri'));
    }

    /**
     * Actualiza perfil operativo (nombre, correo, capacidad y edad corporativa).
     */
    public function updatePerfil(Request $request)
    {
        $user = auth()->user();
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $user->id,
            'capacity' => 'nullable|integer|between:0,40',
            'edad' => 'nullable|integer|min:18',
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Debe ingresar un correo electrónico válido.',
            'email.unique' => 'Este correo ya se encuentra en uso por otro miembro.',
            'capacity.between' => 'La capacidad semanal debe estar entre 0 y 40 horas.',
            'edad.min' => 'La edad debe ser mayor o igual a 18 años.',
        ]);

        $user->update([
            'name' => $request->name,
            'email' => $request->email,
        ]);

        if ($request->has('capacity') || $request->has('edad')) {
            $user->corporation()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'capacity' => $request->input('capacity', 40),
                    'edad' => $request->input('edad'),
                ]
            );
        }

        return redirect()->route('admin.configuracion')->with('success', 'Perfil operativo actualizado correctamente.');
    }

    /**
     * Actualiza contraseña de acceso administrativo.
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
            'Cambio de Contraseña Operativa',
            'Tu contraseña de acceso a la consola de administración fue actualizada exitosamente.',
            $request->ip(),
            $request->userAgent()
        );

        return redirect()->route('admin.configuracion')->with('success', 'Contraseña operativa actualizada con éxito.');
    }

    /**
     * Activa o desactiva 2FA para miembro operativo.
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
                    return redirect()->route('admin.configuracion')->withErrors([
                        'two_factor_code' => 'Ingresa el código TOTP de 6 dígitos generado por tu app autenticadora para confirmar y activar 2FA.',
                    ]);
                }
            }

            $user->two_factor_secret = $secret;
            $user->two_factor_confirmed_at = now();
            $user->save();

            NotificationService::notifySecurityAlert(
                $user,
                'Activación de 2FA Operativo',
                'La autenticación en dos pasos (2FA) ha sido activada y vinculada en tu cuenta de equipo/administración.',
                $request->ip(),
                $request->userAgent()
            );

            return redirect()->route('admin.configuracion')->with('success', 'Autenticación en dos pasos (2FA) activada y guardada correctamente.');
        }

        $user->two_factor_confirmed_at = null;
        $user->save();

        NotificationService::notifySecurityAlert(
            $user,
            'Desactivación de 2FA Operativo',
            'La autenticación en dos pasos (2FA) ha sido desactivada en tu cuenta de equipo/administración.',
            $request->ip(),
            $request->userAgent()
        );

        return redirect()->route('admin.configuracion')->with('success', 'Autenticación en dos pasos (2FA) desactivada con éxito.');
    }

    /**
     * Preferencias de notificaciones operativas.
     */
    public function updateNotificaciones(Request $request)
    {
        $user = auth()->user();
        $user->notification_preferences = [
            'notif_team_assignment' => $request->has('notif_team_assignment') ? 1 : 0,
            'notif_deployments' => $request->has('notif_deployments') ? 1 : 0,
            'notif_security' => $request->has('notif_security') ? 1 : 0,
            'notif_weekly_digest' => $request->has('notif_weekly_digest') ? 1 : 0,
        ];
        $user->save();

        return redirect()->route('admin.configuracion')->with('success', 'Preferencias operativas y de notificaciones guardadas exitosamente.');
    }
}
