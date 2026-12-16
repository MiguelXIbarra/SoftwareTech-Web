<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Project;
use App\Models\User;
use App\Services\ClickUpService;
use App\Services\NotificationService;
use App\Services\ProjectMilestoneService;

class AdminProjectController extends Controller
{
    /**
     * Listado general de proyectos con ordenamiento corporativo por prioridad y fecha.
     */
    public function index()
    {
        $user = auth()->user();

        if ($user->role === 'superadmin') {
            $proyectos = Project::with(['user', 'developer'])
                ->orderedByPriority()
                ->orderBy('id', 'desc')
                ->get();
        } else {
            $proyectos = $user->proyectos()->with(['user', 'developer'])
                ->orderedByPriority()
                ->orderBy('projects.id', 'desc')
                ->get();
        }

        $desarrolladores = User::whereIn('role', ['superadmin', 'admin', 'empleado'])->orderBy('name', 'asc')->get();

        return view('admin.proyectos', compact('proyectos', 'desarrolladores'));
    }

    /**
     * Formulario de creación de un nuevo proyecto corporativo.
     */
    public function create()
    {
        if (!in_array(auth()->user()->role, ['superadmin', 'admin'])) {
            abort(403);
        }

        $clientes = User::where('role', 'cliente')->orderBy('name')->get();
        $desarrolladores = User::whereIn('role', ['superadmin', 'admin', 'empleado'])->orderBy('name')->get();

        return view('admin.proyectos_crear', compact('clientes', 'desarrolladores'));
    }

    /**
     * Almacenamiento y sincronización de nuevo proyecto en ClickUp.
     */
    public function store(Request $request, ClickUpService $clickUpService)
    {
        $request->validate([
            'nombre' => 'required|string|max:255',
            'descripcion' => 'required|string',
            'servicio' => 'required|string',
            'user_id' => 'required|exists:users,id',
            'developer_id' => 'required|exists:users,id',
            'priority' => 'required|string',
            'siguiente_entrega' => 'nullable|date',
        ]);

        $clickupListId = $clickUpService->createProjectList($request->nombre, $request->descripcion);

        $proyecto = Project::create([
            'nombre' => $request->nombre,
            'descripcion' => $request->descripcion,
            'servicio' => $request->servicio,
            'user_id' => $request->user_id,
            'developer_id' => $request->developer_id,
            'priority' => $request->priority,
            'siguiente_entrega' => $request->siguiente_entrega,
            'estado' => 'Prospecto',
            'clickup_list_id' => $clickupListId,
        ]);

        $proyecto->team()->attach($request->developer_id, [
            'importancia' => ucfirst($request->priority),
            'sueldo_proyecto' => 0,
        ]);

        if ($clickupListId) {
            $clickUpService->syncProjectMembers($proyecto);
        }

        return redirect()->route('admin.proyectos.index')
            ->with('success', 'Proyecto registrado y sincronizado en ClickUp exitosamente.');
    }

    /**
     * Formulario de edición de proyecto.
     */
    public function edit($id)
    {
        if (!in_array(auth()->user()->role, ['superadmin', 'admin'])) {
            abort(403);
        }

        $proyecto = Project::with(['user', 'developer', 'team'])->findOrFail($id);
        $clientes = User::where('role', 'cliente')->orderBy('name')->get();
        $desarrolladores = User::whereIn('role', ['superadmin', 'admin', 'empleado'])->orderBy('name')->get();

        return view('admin.proyectos_editar', compact('proyecto', 'clientes', 'desarrolladores'));
    }

    /**
     * Actualización de datos y roles del proyecto.
     */
    public function update(Request $request, $id, ClickUpService $clickUpService)
    {
        if (!in_array(auth()->user()->role, ['superadmin', 'admin'])) {
            abort(403);
        }

        $request->validate([
            'nombre' => 'required|string|max:255',
            'descripcion' => 'required|string',
            'servicio' => 'required|string',
            'user_id' => 'required|exists:users,id',
            'developer_id' => 'required|exists:users,id',
            'priority' => 'required|string|in:critico,alto,medio,bajo',
            'estado' => 'required|string|in:Prospecto,En Desarrollo,En Pruebas,Finalizado',
            'progreso' => 'nullable|numeric|min:0|max:100',
            'siguiente_entrega' => 'nullable|date',
            'clickup_list_id' => 'nullable|string|max:100',
        ]);

        $proyecto = Project::findOrFail($id);

        $proyecto->update([
            'nombre' => $request->nombre,
            'descripcion' => $request->descripcion,
            'servicio' => $request->servicio,
            'user_id' => $request->user_id,
            'developer_id' => $request->developer_id,
            'priority' => $request->priority,
            'estado' => $request->estado,
            'progreso' => $request->progreso ?? $proyecto->progreso,
            'siguiente_entrega' => $request->siguiente_entrega,
            'clickup_list_id' => $request->clickup_list_id,
        ]);

        if ($request->developer_id) {
            $existeEnEquipo = $proyecto->team()->where('user_id', $request->developer_id)->exists();
            if (!$existeEnEquipo) {
                $proyecto->team()->attach($request->developer_id, [
                    'importancia' => ucfirst($request->priority),
                    'sueldo_proyecto' => 0,
                ]);
            }
        }

        if ($proyecto->clickup_list_id) {
            $clickUpService->syncProjectMembers($proyecto);
        }

        NotificationService::notifyDeployment($proyecto, "Se han actualizado las especificaciones y estado del proyecto a '{$proyecto->estado}' con avance del {$proyecto->progreso}%.");

        return redirect()->route('admin.proyectos.index')
            ->with('success', 'Proyecto actualizado y roles sincronizados exitosamente.');
    }

    /**
     * Eliminación suave (soft-delete) de proyecto y remoción en ClickUp.
     */
    public function destroy($id, ClickUpService $clickUpService)
    {
        if (!in_array(auth()->user()->role, ['superadmin', 'admin'])) {
            abort(403, 'No tienes permisos para eliminar proyectos.');
        }

        $proyecto = Project::findOrFail($id);

        if ($proyecto->clickup_list_id) {
            $clickUpService->deleteProjectList($proyecto->clickup_list_id);
        }

        $proyecto->delete();

        return redirect()->route('admin.proyectos.index')->with('success', 'Proyecto eliminado correctamente y enviado a la papelera.');
    }

    /**
     * Restauración de proyecto desde la papelera.
     */
    public function restore($id)
    {
        if (!in_array(auth()->user()->role, ['superadmin', 'admin'])) {
            abort(403, 'No tienes permisos para restaurar proyectos.');
        }

        $proyecto = Project::withTrashed()->findOrFail($id);
        $proyecto->restore();

        return redirect()->route('admin.proyectos.index')->with('success', 'Proyecto restaurado exitosamente.');
    }

    /**
     * Actualización rápida de estado (Kanban / Dashboard).
     */
    public function updateStatus(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:projects,id',
            'estado' => 'required|string|in:Prospecto,En Desarrollo,En Pruebas,Finalizado',
        ]);

        $proyecto = Project::findOrFail($request->id);
        $proyecto->estado = $request->estado;
        $proyecto->save();

        NotificationService::notifyDeployment($proyecto, "El estado del proyecto ha sido actualizado a '{$proyecto->estado}'.");

        return response()->json([
            'success' => true,
            'message' => 'Estado actualizado correctamente.'
        ]);
    }

    /**
     * Asignación y cambio de líder técnico.
     */
    public function updateLeader(Request $request)
    {
        if (!in_array(auth()->user()->role, ['superadmin', 'admin'])) {
            return response()->json(['success' => false, 'message' => 'Acceso denegado.'], 403);
        }

        $request->validate([
            'project_id' => 'required|exists:projects,id',
            'developer_id' => 'required|exists:users,id',
        ]);

        $proyecto = Project::findOrFail($request->project_id);
        $proyecto->developer_id = $request->developer_id;
        $proyecto->save();

        $existeEnEquipo = $proyecto->team()->where('user_id', $request->developer_id)->exists();
        if (!$existeEnEquipo) {
            $proyecto->team()->attach($request->developer_id, [
                'importancia' => 'Crítica',
                'sueldo_proyecto' => 0,
            ]);
        }

        $nuevoLider = User::find($request->developer_id);

        if ($nuevoLider) {
            NotificationService::notifyTeamAssignment($nuevoLider, $proyecto, 'Líder de Proyecto');
        }

        return response()->json([
            'success' => true,
            'developer_id' => $request->developer_id,
            'developer_name' => $nuevoLider ? $nuevoLider->name : 'Sin asignar',
            'message' => 'Líder asignado exitosamente al proyecto.'
        ]);
    }

    /**
     * Persistencia y sincronización de hitos de cobro y entregables del proyecto.
     */
    public function saveMilestones(Request $request, $id, ProjectMilestoneService $milestoneService)
    {
        if (!in_array(auth()->user()->role, ['superadmin', 'admin'])) {
            return response()->json(['success' => false, 'message' => 'No autorizado.'], 403);
        }

        $proyecto = Project::findOrFail($id);

        $request->validate([
            'currency' => 'nullable|string|in:MXN,USD,mxn,usd',
            'milestones' => 'nullable|array',
            'milestones.*.name' => 'required|string|max:255',
            'milestones.*.cost' => 'required|numeric|min:0',
            'milestones.*.currency' => 'nullable|string|in:MXN,USD,mxn,usd',
            'milestones.*.id' => 'nullable',
        ]);

        $milestones = $milestoneService->syncMilestones(
            $proyecto,
            $request->input('milestones', []),
            $request->input('currency', 'MXN')
        );

        return response()->json([
            'success' => true,
            'message' => 'Hitos financieros actualizados con éxito.',
            'currency' => $proyecto->currency ?? 'MXN',
            'milestones' => $milestones
        ]);
    }

    /**
     * Endpoint API para inspección modal en tiempo real del proyecto.
     */
    public function showJson($id)
    {
        $proyecto = Project::with(['user', 'developer', 'team', 'milestones.payments', 'assets'])->findOrFail($id);

        return response()->json([
            'id' => $proyecto->id,
            'nombre' => $proyecto->nombre,
            'descripcion' => $proyecto->descripcion ?? 'Sin descripción técnica asignada.',
            'servicio' => $proyecto->servicio,
            'estado' => $proyecto->estado,
            'priority' => $proyecto->priority ?? 'medio',
            'currency' => $proyecto->currency ?? 'MXN',
            'progreso' => $proyecto->progreso ?? 0,
            'user' => $proyecto->user,
            'developer' => $proyecto->developer,
            'team' => $proyecto->team,
            'milestones' => $proyecto->milestones,
            'assets' => $proyecto->assets,
        ]);
    }
}
