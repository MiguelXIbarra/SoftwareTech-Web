<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\PaymentController;

/*
|--------------------------------------------------------------------------
| Rutas Públicas e Institucionales
|--------------------------------------------------------------------------
*/

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::post('/contacto', [HomeController::class, 'guardarContacto'])->middleware('throttle:10,1')->name('contacto.store');
Route::get('/aviso-de-privacidad', [HomeController::class, 'avisoPrivacidad'])->name('legal.privacidad');
Route::get('/terminos-y-condiciones', [HomeController::class, 'terminosCondiciones'])->name('legal.terminos');

/*
|--------------------------------------------------------------------------
| Descargas Autenticadas y Comprobantes
|--------------------------------------------------------------------------
*/

Route::get('/assets/{id}/download', [AssetController::class, 'download'])->middleware('auth')->name('assets.download');
Route::get('/milestones/{id}/receipt-pdf', [PaymentController::class, 'downloadReceiptPdf'])->middleware('auth')->name('milestones.receiptPdf');

/*
|--------------------------------------------------------------------------
| Módulos de Rutas Especializados
|--------------------------------------------------------------------------
*/

require __DIR__ . '/auth.php';
require __DIR__ . '/portal.php';
require __DIR__ . '/admin.php';
require __DIR__ . '/webhooks.php';
