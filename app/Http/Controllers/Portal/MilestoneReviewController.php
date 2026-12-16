<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Models\Milestone;
use App\Models\User;
use App\Models\ActivityLog;
use App\Mail\MilestoneNotificationMail;

class MilestoneReviewController extends Controller
{
    /**
     * Aprobación formal (Sign-off) de un hito/entregable por parte del cliente.
     */
    public function approve(Request $request, $milestoneId)
    {
        $milestone = Milestone::with('project')->findOrFail($milestoneId);
        $user = auth()->user();

        if ($user->role === 'cliente' && $milestone->project->user_id !== $user->id) {
            abort(403, 'No tienes permisos para aprobar este entregable.');
        }

        $request->validate([
            'approval_notes' => 'nullable|string|max:1000',
        ]);

        $milestone->update([
            'approval_status' => 'approved',
            'approved_at' => now(),
            'approved_by' => $user->id,
            'approval_notes' => $request->input('approval_notes', 'Aprobado conforme por el cliente.'),
            'approval_ip' => $request->ip(),
        ]);

        ActivityLog::log(
            'milestone_approved',
            "El cliente {$user->name} otorgó la aprobación formal (Sign-off) para el hito '{$milestone->name}'.",
            $milestone->project_id,
            [
                'milestone_id' => $milestone->id,
                'milestone_name' => $milestone->name,
                'notes' => $request->input('approval_notes'),
                'approved_at' => now()->toIso8601String(),
            ]
        );

        return back()->with('success', "¡Has aprobado formalmente el hito '{$milestone->name}'! Se ha registrado el acta de conformidad.");
    }

    /**
     * Solicitud de modificaciones o ajustes técnicos por parte del cliente.
     */
    public function requestChanges(Request $request, $milestoneId)
    {
        $milestone = Milestone::with('project.developer')->findOrFail($milestoneId);
        $user = auth()->user();

        if ($user->role === 'cliente' && $milestone->project->user_id !== $user->id) {
            abort(403, 'No tienes permisos sobre este proyecto.');
        }

        $request->validate([
            'feedback_changes' => 'required|string|min:10|max:2000',
        ], [
            'feedback_changes.required' => 'Por favor detalla los ajustes o modificaciones que requieres.',
            'feedback_changes.min' => 'El detalle del ajuste debe contener al menos 10 caracteres.',
        ]);

        $milestone->update([
            'approval_status' => 'changes_requested',
            'feedback_changes' => $request->input('feedback_changes'),
            'feedback_at' => now(),
        ]);

        ActivityLog::log(
            'milestone_changes_requested',
            "El cliente {$user->name} solicitó modificaciones en el hito '{$milestone->name}': \"{$request->feedback_changes}\"",
            $milestone->project_id,
            [
                'milestone_id' => $milestone->id,
                'milestone_name' => $milestone->name,
                'feedback' => $request->feedback_changes,
                'requested_at' => now()->toIso8601String(),
            ]
        );

        try {
            $recipients = collect();
            if ($milestone->project && $milestone->project->developer) {
                $recipients->push($milestone->project->developer);
            } else {
                $recipients = User::whereIn('role', ['superadmin', 'admin'])->get();
            }

            foreach ($recipients->unique('id') as $recipient) {
                Mail::to($recipient->email)->send(new MilestoneNotificationMail($recipient, $milestone, 'changes_requested'));
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo notificar por correo la solicitud de cambios: ' . $e->getMessage());
        }

        return back()->with('info', 'Se han enviado tus observaciones al equipo técnico. Revisaremos los requerimientos de inmediato.');
    }
}
