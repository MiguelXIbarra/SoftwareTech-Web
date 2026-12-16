<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ActivationController;

/*
|--------------------------------------------------------------------------
| Rutas de Autenticación, 2FA y Activación de Cuentas
|--------------------------------------------------------------------------
*/

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login']);

Route::get('/two-factor-challenge', [LoginController::class, 'showTwoFactorForm'])->name('two-factor.login');
Route::post('/two-factor-challenge', [LoginController::class, 'verifyTwoFactor'])->name('two-factor.verify');
Route::post('/two-factor-cancel', [LoginController::class, 'cancelTwoFactor'])->name('two-factor.cancel');

Route::match(['get', 'post'], '/logout', [LoginController::class, 'logout'])->name('logout');

Route::get('/portal/activar/{token}', [ActivationController::class, 'showActivationForm'])->name('portal.activate.form');
Route::post('/portal/activar/{token}', [ActivationController::class, 'activate'])->name('portal.activate.submit');
