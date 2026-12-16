<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Requests\ContactRequest;
use App\Models\Lead;
use App\Services\ClickUpService;

class HomeController extends Controller
{
    public function index()
    {
        return view('home');
    }

    public function guardarContacto(ContactRequest $request, ClickUpService $clickUpService)
    {
        $validated = $request->validated();

        $lead = Lead::create([
            'empresa' => $validated['empresa'] ?? null,
            'email' => $validated['email'],
            'asunto' => $validated['asunto'] ?? null,
            'mensaje' => $validated['mensaje'],
            'ip_address' => $request->ip(),
        ]);

        $clickUpService->createLeadTask($lead);

        $numeroWhatsApp = preg_replace('/\D+/', '', (string) config('services.whatsapp.number', '523328395366')) ?: '523328395366';
        $empresa = $lead->empresa ?? 'No especificada';
        $asunto = $lead->asunto ?? 'Consultoría General';
        
        $textoWhatsApp = urlencode(
            "Hola Software Tech, me interesa una consultoría técnica.\n\n" .
            "*Empresa:* {$empresa}\n" .
            "*Correo:* {$lead->email}\n" .
            "*Asunto:* {$asunto}\n" .
            "*Detalles:* {$lead->mensaje}"
        );

        $whatsappUrl = "https://wa.me/{$numeroWhatsApp}?text={$textoWhatsApp}";

        return response()->json([
            'success' => true,
            'message' => '¡Solicitud registrada con éxito! Te estamos redirigiendo a nuestro canal de WhatsApp para darte atención inmediata.',
            'whatsapp_url' => $whatsappUrl,
        ]);
    }

    public function avisoPrivacidad()
    {
        return view('legal.privacidad');
    }

    public function terminosCondiciones()
    {
        return view('legal.terminos');
    }
}
