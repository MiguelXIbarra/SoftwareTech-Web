<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Models\Project;
use App\Models\User;
use App\Models\TeamCorporation;
use App\Models\WebhookLog;
use App\Mail\EmployeeActivationMail;
use App\Services\ClickUpService;
use App\Http\Controllers\Webhook\ClickUpWebhookController;

class ClickUpSyncController extends Controller
{
    /**
     * Sincronización manual de un proyecto específico o de todos.
     */
    public function syncManual(Request $request)
    {
        if ($request->has('id')) {
            $proyecto = Project::findOrFail($request->id);
            if (!$proyecto->clickup_list_id) {
                return response()->json(['success' => false, 'message' => 'Este proyecto no tiene lista de ClickUp vinculada.'], 400);
            }
            $result = ClickUpWebhookController::syncProjectFromClickUpList($proyecto, $proyecto->clickup_list_id);
            return response()->json([
                'success' => $result['success'],
                'progreso' => $result['progreso'] ?? $proyecto->progreso,
                'message' => $result['success'] ? "Proyecto sincronizado exitosamente ({$result['progreso']}%)." : ($result['error'] ?? 'Error al sincronizar')
            ]);
        }

        return $this->syncAll();
    }

    /**
     * Sincroniza masivamente todos los proyectos vinculados a ClickUp.
     */
    public function syncAll()
    {
        $proyectos = Project::whereNotNull('clickup_list_id')
            ->where('clickup_list_id', '!=', '')
            ->get();

        $synced = 0;
        $failed = 0;

        foreach ($proyectos as $proyecto) {
            $res = ClickUpWebhookController::syncProjectFromClickUpList(
                $proyecto,
                $proyecto->clickup_list_id
            );

            if ($res['success']) {
                $synced++;
            } else {
                $failed++;
            }
        }

        return back()->with('info', "Sincronización completada: {$synced} proyectos actualizados correctamente" . ($failed > 0 ? " ({$failed} con error)." : "."));
    }

    /**
     * Previsualiza los miembros del Workspace de ClickUp disponibles para importar.
     */
    public function preview(ClickUpService $clickUpService)
    {
        if (auth()->user()->role !== 'superadmin') {
            return response()->json(['success' => false, 'message' => 'No autorizado.'], 403);
        }

        if (!$clickUpService->isConfigured()) {
            return response()->json([
                'success' => false,
                'message' => 'ClickUp no está configurado en el sistema.'
            ], 400);
        }

        $workspaceUsers = $clickUpService->getWorkspaceUsers();
        $clickUpError = $clickUpService->getLastError();

        if (empty($workspaceUsers) && !empty($clickUpError)) {
            return response()->json([
                'success' => false,
                'message' => "ClickUp reportó: {$clickUpError}. Verifica tu Token de API o genera uno nuevo en ClickUp si reiniciaste tu Workspace."
            ], 400);
        }

        $existingUsers = User::all()->keyBy(function ($u) {
            return strtolower(trim($u->email));
        });

        $available = [];
        $existing = [];

        foreach ($workspaceUsers as $email => $u) {
            if ($existingUsers->has($email)) {
                $localUser = $existingUsers->get($email);
                if (empty($localUser->clickup_user_id) && !empty($u['id']) && !$localUser->isClient()) {
                    $localUser->clickup_user_id = $u['id'];
                    $localUser->saveQuietly();
                }

                $existing[] = [
                    'id' => $localUser->id,
                    'name' => $localUser->name,
                    'email' => $localUser->email,
                    'role' => $localUser->role,
                    'active' => $localUser->active,
                    'clickup_id' => $u['id'],
                    'status' => $localUser->active == 1 ? 'Activo' : 'Pendiente de Activación',
                ];
            } else {
                $available[] = [
                    'clickup_id' => $u['id'],
                    'name' => $u['username'] ?: explode('@', $email)[0],
                    'email' => $email,
                    'clickup_role' => $u['role'] ?? null,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'total_clickup' => count($workspaceUsers),
            'available' => $available,
            'already_in_portal' => $existing,
        ]);
    }

    /**
     * Importa masivamente usuarios desde ClickUp al equipo corporativo.
     */
    public function import(Request $request, ClickUpService $clickUpService)
    {
        if (auth()->user()->role !== 'superadmin') {
            return response()->json(['success' => false, 'message' => 'No autorizado.'], 403);
        }

        $request->validate([
            'users' => 'required|array|min:1',
            'users.*.name' => 'required|string|max:255',
            'users.*.email' => 'required|email|max:255',
            'users.*.clickup_id' => 'required|string|max:100',
            'users.*.role' => 'nullable|string|in:empleado,admin,superadmin',
            'send_emails' => 'nullable|boolean',
        ]);

        $imported = [];
        $shouldSendEmails = $request->boolean('send_emails', true);

        foreach ($request->users as $userData) {
            $email = strtolower(trim($userData['email']));

            $existing = User::where('email', $email)->first();
            if ($existing) {
                if (empty($existing->clickup_user_id)) {
                    $existing->clickup_user_id = $userData['clickup_id'];
                    $existing->save();
                }
                continue;
            }

            $token = Str::random(60);
            $userRole = $userData['role'] ?? 'empleado';

            $user = User::create([
                'name' => $userData['name'],
                'email' => $email,
                'password' => Hash::make(Str::random(24)),
                'role' => $userRole,
                'clickup_user_id' => $userData['clickup_id'],
                'active' => 0,
                'activation_token' => $token,
                'activation_token_expires_at' => now()->addHours(24),
            ]);

            TeamCorporation::create([
                'user_id' => $user->id,
                'capacity' => 40,
                'edad' => null,
            ]);

            $activationUrl = route('portal.activate.form', $token);
            $emailSent = false;

            if ($shouldSendEmails) {
                $maxRetries = 2;
                for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                    try {
                        Mail::to($user->email)->send(new EmployeeActivationMail($user, $activationUrl));
                        $emailSent = true;
                        break;
                    } catch (\Exception $e) {
                        Log::warning("ClickUp Import: Intento {$attempt} al enviar email a {$user->email} falló: " . $e->getMessage());
                        if ($attempt < $maxRetries) {
                            sleep(2);
                        } else {
                            Log::error("ClickUp Import: Error definitivo enviando email de activación a {$user->email} - " . $e->getMessage());
                        }
                    }
                }
                usleep(1200000);
            }

            $imported[] = [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'activation_url' => $activationUrl,
                'email_sent' => $emailSent,
            ];
        }

        return response()->json([
            'success' => true,
            'message' => count($imported) . ' usuarios importados exitosamente desde ClickUp.',
            'imported' => $imported,
        ]);
    }

    /**
     * Reintenta un webhook fallido de ClickUp.
     */
    public function retryWebhook($id)
    {
        $log = WebhookLog::findOrFail($id);
        $log->increment('attempts');

        if (!$log->list_id) {
            $log->update([
                'status' => 'ignored',
                'error_message' => 'No cuenta con list_id válido para reintentar.',
            ]);
            return back()->with('error', 'El webhook no tiene un ID de lista válido para reintentar.');
        }

        $proyecto = $log->project ?? Project::where('clickup_list_id', $log->list_id)->first();

        if (!$proyecto) {
            $log->update([
                'status' => 'ignored',
                'error_message' => "No se encontró proyecto para la lista {$log->list_id}",
            ]);
            return back()->with('error', "No se encontró ningún proyecto vinculado a la lista {$log->list_id}.");
        }

        $result = ClickUpWebhookController::syncProjectFromClickUpList(
            $proyecto,
            $log->list_id
        );

        if ($result['success']) {
            $log->update([
                'status' => 'success',
                'error_message' => null,
                'project_id' => $proyecto->id,
                'processed_at' => now(),
            ]);
            return back()->with('success', "Webhook reintentado con éxito. Proyecto '{$proyecto->nombre}' actualizado.");
        } else {
            $log->update([
                'status' => 'failed',
                'error_message' => $result['error'],
                'processed_at' => now(),
            ]);
            return back()->with('error', 'Fallo al reintentar webhook: ' . $result['error']);
        }
    }
}
