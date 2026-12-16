<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminProjectController;
use App\Http\Controllers\Admin\AdminTeamController;
use App\Http\Controllers\Admin\AdminClientController;
use App\Http\Controllers\Admin\AdminSettingsController;
use App\Http\Controllers\Admin\ClickUpSyncController;
use App\Http\Controllers\Auth\ActivationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\AssetController;

/*
|--------------------------------------------------------------------------
| Rutas de la Consola Administrativa (Staff, PMs y Directores)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:superadmin,admin,empleado'])->prefix('console')->name('admin.')->group(function () {
    // Dashboard Ejecutivo
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

    // Módulo de Talento y Equipo (Superadmin)
    Route::middleware(['role:superadmin'])->group(function () {
        Route::get('/equipo', [AdminTeamController::class, 'index'])->name('equipo');
        Route::get('/equipo/crear', [AdminTeamController::class, 'create'])->name('equipo.crear');
        Route::post('/equipo/store', [AdminTeamController::class, 'store'])->name('equipo.store');
        Route::get('/equipo/clickup/preview', [ClickUpSyncController::class, 'preview'])->name('equipo.clickup.preview');
        Route::post('/equipo/clickup/import', [ClickUpSyncController::class, 'import'])->name('equipo.clickup.import');
        Route::post('/equipo/{id}/send-activation', [AdminTeamController::class, 'sendActivation'])->name('equipo.sendActivation');
        Route::get('/equipo/{id}/editar', [AdminTeamController::class, 'edit'])->name('equipo.editar');
        Route::match(['put', 'post'], '/equipo/{id}', [AdminTeamController::class, 'update'])->name('equipo.update');
        Route::delete('/equipo/{id}', [AdminTeamController::class, 'destroy'])->name('equipo.destroy');
    });

    // Módulo de Clientes y Proyectos (Superadmin y Admin)
    Route::middleware(['role:superadmin,admin'])->group(function () {
        Route::get('/clientes', [AdminClientController::class, 'index'])->name('clientes.index');
        Route::post('/clientes/store', [ActivationController::class, 'storeCliente'])->name('clientes.store');

        Route::get('/proyectos/crear', [AdminProjectController::class, 'create'])->name('proyectos.crear');
        Route::post('/proyectos/store', [AdminProjectController::class, 'store'])->name('proyectos.store');
        Route::get('/proyectos/{id}/editar', [AdminProjectController::class, 'edit'])->name('proyectos.editar');
        Route::put('/proyectos/{id}', [AdminProjectController::class, 'update'])->name('proyectos.update');
        Route::delete('/proyectos/{id}', [AdminProjectController::class, 'destroy'])->name('proyectos.destroy');
        Route::post('/proyectos/restaurar/{id}', [AdminProjectController::class, 'restore'])->name('proyectos.restore');
        Route::post('/proyectos/sync-clickup', [ClickUpSyncController::class, 'syncManual'])->name('proyectos.syncClickup');
        Route::post('/proyectos/sync-all-clickup', [ClickUpSyncController::class, 'syncAll'])->name('proyectos.syncAllClickup');
        Route::post('/webhooks/{id}/retry', [ClickUpSyncController::class, 'retryWebhook'])->name('webhooks.retry');
        Route::post('/milestones/{id}/toggle-payment', [PaymentController::class, 'togglePaymentStatus'])->name('milestones.togglePayment');
        Route::post('/milestones/{id}/set-review', [PaymentController::class, 'setReviewStatus'])->name('milestones.setReview');
        Route::post('/proyectos/update-leader', [AdminProjectController::class, 'updateLeader'])->name('proyectos.updateLeader');
        Route::delete('/assets/{id}', [AssetController::class, 'destroy'])->name('assets.destroy');
        Route::post('/proyectos/{id}/milestones/save', [AdminProjectController::class, 'saveMilestones'])->name('proyectos.milestones.save');
    });

    // Vista de Proyectos (Accesible para Superadmin, Admin y Empleado)
    Route::get('/proyectos', [AdminProjectController::class, 'index'])->name('proyectos.index');
    Route::post('/proyectos/update-status', [AdminProjectController::class, 'updateStatus'])->name('proyectos.updateStatus');
    Route::get('/api/proyectos/{id}', [AdminProjectController::class, 'showJson'])->name('api.proyectos.show');

    // Configuración operativa y de seguridad (Staff)
    Route::get('/configuracion', [AdminSettingsController::class, 'index'])->name('configuracion');
    Route::put('/configuracion/perfil', [AdminSettingsController::class, 'updatePerfil'])->name('configuracion.perfil');
    Route::put('/configuracion/password', [AdminSettingsController::class, 'updatePassword'])->name('configuracion.password');
    Route::put('/configuracion/2fa', [AdminSettingsController::class, 'updateTwoFactor'])->name('configuracion.twofactor');
    Route::put('/configuracion/notificaciones', [AdminSettingsController::class, 'updateNotificaciones'])->name('configuracion.notificaciones');

    // Gestión de Archivos y Entregables
    Route::post('/proyectos/{id}/assets', [AssetController::class, 'storeProjectAsset'])->name('proyectos.assets.store');
    Route::post('/milestones/{id}/receipt', [AssetController::class, 'uploadMilestoneReceipt'])->name('milestones.receipt.store');
});
