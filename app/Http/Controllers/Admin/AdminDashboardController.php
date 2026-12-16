<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;

class AdminDashboardController extends Controller
{
    /**
     * Dashboard ejecutivo y métricas globales de proyectos, fases y equipo.
     */
    public function index()
    {
        $user = auth()->user();

        $totalProyectosGlobal = Project::count();
        $promedioProgresoGlobal = $totalProyectosGlobal > 0 ? round(Project::avg('progreso'), 1) : 0;

        $fasesGlobal = [
            'proyectosProspecto' => Project::where('estado', 'Prospecto')->count(),
            'proyectosDesarrollo' => Project::where('estado', 'En Desarrollo')->count(),
            'proyectosPruebas' => Project::where('estado', 'En Pruebas')->count(),
            'proyectosFinalizados' => Project::where('estado', 'Finalizado')->count(),
        ];

        $totalPorFasesGlobal = array_sum($fasesGlobal);

        if ($user->role === 'superadmin') {
            $proyectos = Project::with(['user', 'developer'])->get();
            $clientesRegistrados = User::where('role', 'cliente')->count();
            $proyectosActivos = Project::active()->count();
            $invitacionesPendientes = 0;
        } else {
            $proyectos = $user->proyectos()->with(['user', 'developer'])->get();
            $clientesRegistrados = 0;
            $proyectosActivos = $proyectos->whereIn('estado', ['En Desarrollo', 'En Pruebas'])->count();
            $invitacionesPendientes = 0;
        }

        return view('admin.dashboard', compact(
            'proyectos',
            'clientesRegistrados',
            'proyectosActivos',
            'invitacionesPendientes',
            'totalProyectosGlobal',
            'promedioProgresoGlobal',
            'fasesGlobal',
            'totalPorFasesGlobal'
        ));
    }
}
