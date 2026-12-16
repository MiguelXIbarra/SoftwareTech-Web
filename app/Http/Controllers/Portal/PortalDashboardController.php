<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Project;
use App\Services\PaymentGatewayService;

class PortalDashboardController extends Controller
{
    /**
     * Vista principal del Portal del Cliente con sus proyectos corporativos.
     */
    public function index()
    {
        $user = auth()->user();
        $proyectos = Project::where('user_id', $user->id)->get();

        return view('portal.dashboard', compact('proyectos'));
    }

    /**
     * Vista de detalle del proyecto del cliente con hitos y pasarelas configuradas.
     */
    public function proyecto($id, PaymentGatewayService $gateways)
    {
        $user = auth()->user();

        if (in_array($user->role, ['superadmin', 'admin'])) {
            $proyecto = Project::with(['user', 'developer', 'team', 'milestones', 'assets'])->findOrFail($id);
        } else {
            $proyecto = Project::with(['user', 'developer', 'team', 'milestones', 'assets'])
                 ->where('user_id', $user->id)
                 ->findOrFail($id);
        }

        $stripeConfigured = $gateways->isStripeConfigured();
        $paypalConfigured = $gateways->isPayPalConfigured();

        return view('portal.proyecto', compact('proyecto', 'stripeConfigured', 'paypalConfigured'));
    }

    /**
     * Almacenamiento inicial de solicitud de proyecto.
     */
    public function store(Request $request)
    {
        $tokenClickUp = config('services.clickup.token');
        $folderId = config('services.clickup.folder_id');
        $clickupListId = null;

        if ($tokenClickUp && $folderId) {
            try {
                $response = Http::withHeaders([
                    'Authorization' => $tokenClickUp,
                    'Content-Type' => 'application/json',
                ])->timeout(10)->post("https://api.clickup.com/api/v2/folder/{$folderId}/list", [
                    'name' => $request->nombre,
                ]);

                if ($response->successful()) {
                    $clickupListId = $response->json('id') ?? null;
                } else {
                    Log::warning("No se pudo crear la lista en ClickUp: " . $response->body());
                }
            } catch (\Exception $e) {
                Log::error("Error de conexión al crear lista en ClickUp: " . $e->getMessage());
            }
        }

        return Project::create([
            'nombre' => $request->nombre,
            'descripcion' => $request->descripcion,
            'servicio' => $request->servicio,
            'user_id' => auth()->id(),
            'developer_id' => $request->developer_id,
            'priority' => $request->priority,
            'siguiente_entrega' => $request->siguiente_entrega,
            'estado' => 'Prospecto',
            'clickup_list_id' => $clickupListId,
        ]);
    }
}
