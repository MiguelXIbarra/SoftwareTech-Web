<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\ClickUpService;
use App\Services\PaymentGatewayService;
use App\Services\ProjectMilestoneService;
use App\Http\Controllers\Portal\PortalDashboardController;
use App\Http\Controllers\Portal\PortalSettingsController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminSettingsController;
use App\Http\Controllers\Admin\AdminProjectController;
use App\Http\Controllers\Admin\AdminClientController;
use App\Http\Controllers\Admin\AdminTeamController;
use App\Http\Controllers\Admin\ClickUpSyncController;

/**
 * PortalController actúa como Facade / Bridge de compatibilidad hacia atrás,
 * delegando la ejecución a los controladores modulares especializados.
 */
class PortalController extends Controller
{
    // ==========================================
    // PORTAL CLIENTE (PortalDashboardController & PortalSettingsController)
    // ==========================================

    public function index()
    {
        return app(PortalDashboardController::class)->index();
    }

    public function proyecto($id, PaymentGatewayService $gateways)
    {
        return app(PortalDashboardController::class)->proyecto($id, $gateways);
    }

    public function store(Request $request)
    {
        return app(PortalDashboardController::class)->store($request);
    }

    public function configuracion()
    {
        return app(PortalSettingsController::class)->configuracion();
    }

    public function updatePerfil(Request $request)
    {
        return app(PortalSettingsController::class)->updatePerfil(app(\App\Http\Requests\UpdateProfileRequest::class));
    }

    public function updatePassword(Request $request)
    {
        return app(PortalSettingsController::class)->updatePassword(app(\App\Http\Requests\UpdatePasswordRequest::class));
    }

    public function updateTwoFactor(Request $request)
    {
        return app(PortalSettingsController::class)->updateTwoFactor($request);
    }

    public function updateNotificaciones(Request $request)
    {
        return app(PortalSettingsController::class)->updateNotificaciones($request);
    }

    public function updatePreferencias(Request $request)
    {
        return app(PortalSettingsController::class)->updatePreferencias($request);
    }

    // ==========================================
    // CONSOLA ADMINISTRATIVA (DASHBOARD & AJUSTES)
    // ==========================================

    public function adminDashboard()
    {
        return app(AdminDashboardController::class)->index();
    }

    public function adminConfiguracion()
    {
        return app(AdminSettingsController::class)->index();
    }

    public function adminUpdatePerfil(Request $request)
    {
        return app(AdminSettingsController::class)->updatePerfil($request);
    }

    public function adminUpdatePassword(Request $request)
    {
        return app(AdminSettingsController::class)->updatePassword(app(\App\Http\Requests\UpdatePasswordRequest::class));
    }

    public function adminUpdateTwoFactor(Request $request)
    {
        return app(AdminSettingsController::class)->updateTwoFactor($request);
    }

    public function adminUpdateNotificaciones(Request $request)
    {
        return app(AdminSettingsController::class)->updateNotificaciones($request);
    }

    // ==========================================
    // GESTIÓN DE PROYECTOS (AdminProjectController)
    // ==========================================

    public function adminProyectos()
    {
        return app(AdminProjectController::class)->index();
    }

    public function adminProyectosCrear()
    {
        return app(AdminProjectController::class)->create();
    }

    public function adminProyectosStore(Request $request, ClickUpService $clickUpService)
    {
        return app(AdminProjectController::class)->store($request, $clickUpService);
    }

    public function adminProyectosEditar($id)
    {
        return app(AdminProjectController::class)->edit($id);
    }

    public function adminProyectosUpdate(Request $request, $id, ClickUpService $clickUpService)
    {
        return app(AdminProjectController::class)->update($request, $id, $clickUpService);
    }

    public function destroy($id, ClickUpService $clickUpService)
    {
        return app(AdminProjectController::class)->destroy($id, $clickUpService);
    }

    public function restore($id)
    {
        return app(AdminProjectController::class)->restore($id);
    }

    public function updateStatus(Request $request)
    {
        return app(AdminProjectController::class)->updateStatus($request);
    }

    public function updateLeader(Request $request)
    {
        return app(AdminProjectController::class)->updateLeader($request);
    }

    public function saveProjectMilestones(Request $request, $id)
    {
        return app(AdminProjectController::class)->saveMilestones($request, $id, app(ProjectMilestoneService::class));
    }

    public function getProyectoJson($id)
    {
        return app(AdminProjectController::class)->showJson($id);
    }

    // ==========================================
    // GESTIÓN DE CLIENTES (AdminClientController)
    // ==========================================

    public function adminClientes()
    {
        return app(AdminClientController::class)->index();
    }

    // ==========================================
    // GESTIÓN DE EQUIPO (AdminTeamController)
    // ==========================================

    public function adminEquipo()
    {
        return app(AdminTeamController::class)->index();
    }

    public function adminEquipoCrear()
    {
        return app(AdminTeamController::class)->create();
    }

    public function adminEquipoStore(Request $request, ClickUpService $clickUpService)
    {
        return app(AdminTeamController::class)->store($request, $clickUpService);
    }

    public function adminEquipoEditar($id)
    {
        return app(AdminTeamController::class)->edit($id);
    }

    public function adminEquipoUpdate(Request $request, $id, ClickUpService $clickUpService)
    {
        return app(AdminTeamController::class)->update($request, $id, $clickUpService);
    }

    public function adminEquipoDestroy($id)
    {
        return app(AdminTeamController::class)->destroy($id);
    }

    public function adminEquipoSendActivation($id)
    {
        return app(AdminTeamController::class)->sendActivation($id);
    }

    // ==========================================
    // INTEGRACIONES Y CLICKUP (ClickUpSyncController)
    // ==========================================

    public function syncClickUpManual(Request $request)
    {
        return app(ClickUpSyncController::class)->syncManual($request);
    }

    public function adminSyncAllClickUp()
    {
        return app(ClickUpSyncController::class)->syncAll();
    }

    public function adminEquipoClickUpPreview(ClickUpService $clickUpService)
    {
        return app(ClickUpSyncController::class)->preview($clickUpService);
    }

    public function adminEquipoClickUpImport(Request $request, ClickUpService $clickUpService)
    {
        return app(ClickUpSyncController::class)->import($request, $clickUpService);
    }

    public function adminRetryWebhook($id)
    {
        return app(ClickUpSyncController::class)->retryWebhook($id);
    }
}
