<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Models\User;
use App\Models\Project;
use App\Models\TeamCorporation;
use App\Mail\EmployeeActivationMail;
use App\Services\ClickUpService;

class AdminTeamController extends Controller
{
    /**
     * Directorio de talento y equipo de ingeniería.
     */
    public function index()
    {
        if (auth()->user()->role !== 'superadmin') {
            abort(403);
        }

        $miembros = User::whereIn('role', ['superadmin', 'admin', 'empleado'])
            ->with(['corporation', 'proyectos', 'proyectosLiderados'])
            ->orderBy('role', 'asc')
            ->get();

        return view('admin.equipo.index', compact('miembros'));
    }

    /**
     * Formulario de alta para un nuevo colaborador.
     */
    public function create()
    {
        if (auth()->user()->role !== 'superadmin') {
            abort(403);
        }

        $proyectos = Project::all();
        return view('admin.equipo.crear', compact('proyectos'));
    }

    /**
     * Alta de colaborador y vinculación en ClickUp.
     */
    public function store(Request $request, ClickUpService $clickUpService)
    {
        if (auth()->user()->role !== 'superadmin') {
            abort(403);
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
            'role' => 'required|in:admin,empleado',
            'clickup_user_id' => 'nullable|string|max:100',
            'edad' => 'nullable|integer|min:18',
            'capacity' => 'required|integer|between:0,40',
            'proyectos' => 'nullable|array',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => bcrypt($data['password']),
            'role' => $data['role'],
            'clickup_user_id' => $data['clickup_user_id'] ?? null,
        ]);

        if (empty($user->clickup_user_id)) {
            $clickUpService->resolveClickUpUserId($user);
        }

        TeamCorporation::create([
            'user_id' => $user->id,
            'edad' => $data['edad'],
            'capacity' => $data['capacity'],
        ]);

        $syncData = [];
        $affectedProjects = [];
        if (!empty($request->proyectos)) {
            foreach ($request->proyectos as $proy) {
                if (!empty($proy['id'])) {
                    $syncData[$proy['id']] = [
                        'sueldo_proyecto' => $proy['sueldo'] ?? 0,
                        'importancia' => $proy['importancia'] ?? 'Media'
                    ];
                    $affectedProjects[] = $proy['id'];

                    if (!empty($proy['es_lider']) && $proy['es_lider'] == '1') {
                        Project::where('id', $proy['id'])->update(['developer_id' => $user->id]);
                    }
                }
            }
        }
        $user->proyectos()->sync($syncData);

        foreach ($affectedProjects as $proyId) {
            $proyModel = Project::find($proyId);
            if ($proyModel && $proyModel->clickup_list_id) {
                $clickUpService->syncProjectMembers($proyModel);
            }
        }

        return redirect()->route('admin.equipo')->with('success', 'Miembro operativo integrado y sincronizado.');
    }

    /**
     * Formulario de edición de colaborador y roles asignados.
     */
    public function edit($id)
    {
        if (auth()->user()->role !== 'superadmin') {
            abort(403);
        }

        $miembro = User::with(['corporation', 'proyectos'])->findOrFail($id);

        if (!in_array($miembro->role, ['superadmin', 'admin', 'empleado'])) {
            abort(404);
        }

        $proyectos = Project::all();
        return view('admin.equipo.editar', compact('miembro', 'proyectos'));
    }

    /**
     * Actualización de datos de colaborador y permisos en listas de ClickUp.
     */
    public function update(Request $request, $id, ClickUpService $clickUpService)
    {
        if (auth()->user()->role !== 'superadmin') {
            abort(403);
        }

        $miembro = User::findOrFail($id);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $miembro->id,
            'password' => 'nullable|string|min:8',
            'role' => 'required|in:superadmin,admin,empleado',
            'clickup_user_id' => 'nullable|string|max:100',
            'edad' => 'nullable|integer|min:18',
            'capacity' => 'required|integer|between:0,40',
            'proyectos' => 'nullable|array',
        ]);

        $miembro->name = $data['name'];
        $miembro->email = $data['email'];
        $miembro->role = $data['role'];
        if (array_key_exists('clickup_user_id', $data)) {
            $miembro->clickup_user_id = $data['clickup_user_id'];
        }
        if (!empty($data['password'])) {
            $miembro->password = bcrypt($data['password']);
        }
        $miembro->save();

        if (empty($miembro->clickup_user_id)) {
            $clickUpService->resolveClickUpUserId($miembro);
        }

        $miembro->corporation()->updateOrCreate(
            ['user_id' => $miembro->id],
            ['edad' => $data['edad'], 'capacity' => $data['capacity']]
        );

        $syncData = [];
        $affectedProjects = $miembro->proyectos->pluck('id')->toArray();

        if (!empty($request->proyectos)) {
            foreach ($request->proyectos as $proy) {
                if (!empty($proy['id'])) {
                    $syncData[$proy['id']] = [
                        'sueldo_proyecto' => $proy['sueldo'] ?? 0,
                        'importancia' => $proy['importancia'] ?? 'Media',
                    ];
                    $affectedProjects[] = $proy['id'];

                    $esLider = !empty($proy['es_lider']) && $proy['es_lider'] == '1';
                    if ($esLider) {
                        Project::where('id', $proy['id'])->update(['developer_id' => $miembro->id]);
                    } else {
                        $proyModel = Project::find($proy['id']);
                        if ($proyModel && $proyModel->developer_id == $miembro->id) {
                            $proyModel->developer_id = null;
                            $proyModel->save();
                        }
                    }
                }
            }
        }

        $miembro->proyectos()->sync($syncData);

        $affectedProjects = array_unique($affectedProjects);
        foreach ($affectedProjects as $proyId) {
            $proyModel = Project::find($proyId);
            if ($proyModel && $proyModel->clickup_list_id) {
                $clickUpService->syncProjectMembers($proyModel);
            }
        }

        return redirect()->route('admin.equipo')->with('success', 'Ecosistema de personal y permisos en ClickUp actualizados.');
    }

    /**
     * Eliminación de colaborador.
     */
    public function destroy($id)
    {
        if (auth()->user()->role !== 'superadmin') {
            abort(403);
        }

        $miembro = User::findOrFail($id);

        if ($miembro->id === auth()->id()) {
            abort(400);
        }

        $miembro->delete();

        return redirect()->route('admin.equipo')->with('success', 'Registro purgado del sistema.');
    }

    /**
     * Envío o reenvío de invitación con token de activación.
     */
    public function sendActivation($id)
    {
        if (auth()->user()->role !== 'superadmin') {
            return response()->json(['success' => false, 'message' => 'No autorizado.'], 403);
        }

        $user = User::findOrFail($id);

        if ($user->isClient()) {
            return response()->json(['success' => false, 'message' => 'Los clientes se gestionan desde el panel de clientes.'], 400);
        }

        if (empty($user->activation_token) || ($user->activation_token_expires_at && $user->activation_token_expires_at->isPast())) {
            $user->activation_token = Str::random(60);
            $user->active = 0;
        }
        $user->activation_token_expires_at = now()->addHours(24);
        $user->save();

        $activationUrl = route('portal.activate.form', $user->activation_token);
        $emailSent = false;
        $errorMessage = null;

        try {
            Mail::to($user->email)->send(new EmployeeActivationMail($user, $activationUrl));
            $emailSent = true;
        } catch (\Exception $e) {
            $errorMessage = $e->getMessage();
            Log::error("Error enviando email de activación a {$user->email}: " . $e->getMessage());
        }

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'email_sent' => $emailSent,
                'activation_url' => $activationUrl,
                'user_name' => $user->name,
                'user_email' => $user->email,
                'message' => $emailSent
                    ? "Correo de activación enviado exitosamente a {$user->email}."
                    : "No se pudo enviar el correo automáticamente ({$errorMessage}), pero puedes copiar el enlace directo.",
            ]);
        }

        $msg = $emailSent
            ? "Correo de activación enviado a {$user->email}."
            : "Enlace generado. No se pudo enviar el correo automático.";

        return redirect()->route('admin.equipo')
            ->with('success', $msg)
            ->with('activation_link', $activationUrl)
            ->with('user_name', $user->name);
    }
}
