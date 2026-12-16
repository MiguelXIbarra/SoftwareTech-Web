<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Portal\PortalDashboardController;
use App\Http\Controllers\Portal\PortalSettingsController;
use App\Http\Controllers\Portal\MilestoneReviewController;
use App\Http\Controllers\PaymentController;

/*
|--------------------------------------------------------------------------
| Rutas del Portal del Cliente (Área Privada B2B)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:cliente'])->prefix('portal')->name('portal.')->group(function () {
    // Dashboard y Proyectos
    Route::get('/dashboard', [PortalDashboardController::class, 'index'])->name('dashboard');
    Route::get('/proyecto/{id}', [PortalDashboardController::class, 'proyecto'])->name('proyecto');

    // Configuración, Perfil y Seguridad 2FA
    Route::get('/configuracion', [PortalSettingsController::class, 'configuracion'])->name('configuracion');
    Route::put('/configuracion/perfil', [PortalSettingsController::class, 'updatePerfil'])->name('configuracion.perfil');
    Route::put('/configuracion/password', [PortalSettingsController::class, 'updatePassword'])->name('configuracion.password');
    Route::put('/configuracion/2fa', [PortalSettingsController::class, 'updateTwoFactor'])->name('configuracion.twofactor');
    Route::put('/configuracion/notificaciones', [PortalSettingsController::class, 'updateNotificaciones'])->name('configuracion.notificaciones');
    Route::put('/configuracion/preferencias', [PortalSettingsController::class, 'updatePreferencias'])->name('configuracion.preferencias');

    // Pasarelas y Procesamiento de Pagos de Hitos
    Route::post('/milestones/{id}/pay-card', [PaymentController::class, 'payWithCard'])->middleware('throttle:10,1')->name('milestones.payCard');
    Route::post('/milestones/{id}/stripe/checkout', [PaymentController::class, 'checkoutStripe'])->middleware('throttle:10,1')->name('milestones.stripe.checkout');
    Route::get('/milestones/{id}/stripe/success', [PaymentController::class, 'stripeSuccess'])->name('milestones.stripe.success');
    Route::get('/milestones/{id}/stripe/cancel', [PaymentController::class, 'stripeCancel'])->name('milestones.stripe.cancel');
    Route::post('/milestones/{id}/paypal/create', [PaymentController::class, 'createPayPalOrder'])->middleware('throttle:10,1')->name('milestones.paypal.create');
    Route::get('/milestones/{id}/paypal/capture', [PaymentController::class, 'capturePayPalOrder'])->name('milestones.paypal.capture');
    Route::get('/milestones/{id}/paypal/cancel', [PaymentController::class, 'paypalCancel'])->name('milestones.paypal.cancel');
    Route::post('/milestones/{id}/comprobante', [PaymentController::class, 'uploadReceipt'])->name('milestones.comprobante');

    // Aprobación y Revisión de Entregables por el Cliente
    Route::post('/milestones/{id}/approve', [MilestoneReviewController::class, 'approve'])->name('milestones.approve');
    Route::post('/milestones/{id}/request-changes', [MilestoneReviewController::class, 'requestChanges'])->name('milestones.requestChanges');
});
