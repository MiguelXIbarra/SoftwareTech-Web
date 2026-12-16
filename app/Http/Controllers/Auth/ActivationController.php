<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;

class ActivationController extends Controller
{
    public function showActivationForm($token)
    {
        $user = User::where('activation_token', $token)->firstOrFail();

        if ($this->isTokenExpired($user)) {
            $errorBag = (new ViewErrorBag())->put('default', new MessageBag([
                'token' => 'Este enlace de activación ha expirado (vigencia máxima de 24 horas). Solicita al administrador que reenvíe tu invitación.',
            ]));

            return response()->view('auth.activate', [
                'user' => $user,
                'token' => $token,
                'tokenExpired' => true,
                'errors' => $errorBag,
            ], 410);
        }

        return view('auth.activate', compact('user', 'token'));
    }

    public function activate(Request $request, $token)
    {
        $user = User::where('activation_token', $token)->firstOrFail();

        if ($this->isTokenExpired($user)) {
            return redirect()->route('portal.activate.form', $token);
        }

        $request->validate([
            'password' => 'required|min:8|confirmed',
        ], [
            'password.required' => 'Debes ingresar una contraseña.',
            'password.min' => 'La contraseña debe contener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
        ]);

        $user->update([
            'password' => $request->password,
            'active' => 1,
            'activation_token' => null,
            'activation_token_expires_at' => null,
        ]);

        ActivityLog::log(
            'account_activated',
            "El usuario {$user->name} ({$user->email}) activó su cuenta mediante enlace temporal.",
            null,
            ['user_id' => $user->id],
            $user->id
        );

        return redirect()->route('login')->with('success', '¡Cuenta activada correctamente! Ya puedes iniciar sesión.');
    }

    public function storeCliente(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
        ]);

        $token = Str::random(60);

        User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make(Str::random(16)),
            'role' => 'cliente',
            'active' => 0,
            'activation_token' => $token,
            'activation_token_expires_at' => now()->addHours(24),
        ]);

        $linkActivacion = route('portal.activate.form', $token);

        return redirect('/console/clientes')->with([
            'success' => 'Cliente registrado exitosamente en el sistema.',
            'cliente_nombre' => $request->name,
            'activation_link' => $linkActivacion,
        ]);
    }

    private function isTokenExpired(User $user): bool
    {
        return $user->activation_token_expires_at !== null
            && $user->activation_token_expires_at->isPast();
    }
}
