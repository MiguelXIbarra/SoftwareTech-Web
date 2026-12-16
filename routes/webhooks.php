<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Webhook\ClickUpWebhookController;
use App\Http\Controllers\Webhook\PaymentWebhookController;

/*
|--------------------------------------------------------------------------
| Rutas de Webhooks y APIs Externas
|--------------------------------------------------------------------------
*/

Route::post('/api/clickup/webhook', [ClickUpWebhookController::class, 'handle']);
Route::post('/api/stripe/webhook', [PaymentWebhookController::class, 'handleStripe'])->name('webhooks.stripe');
Route::post('/api/paypal/webhook', [PaymentWebhookController::class, 'handlePayPal'])->name('webhooks.paypal');
