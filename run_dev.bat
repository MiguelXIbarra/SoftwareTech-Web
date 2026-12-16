@echo off
TITLE Software Technologies - ST-Web Unified Dev Launcher
COLOR 0B

echo ============================================================================
echo   SOFTWARE TECHNOLOGIES - PLATAFORMA CENTRAL ST-WEB
echo   Enterprise Core Platform - Laravel 12 and Vite
echo ============================================================================
echo.

cd /d "%~dp0"

echo [1/2] Iniciando Servidor Backend (Laravel en http://127.0.0.1:8000)...
start "ST-Web Backend Server" cmd /k "php artisan serve --port=8000"

echo [2/2] Iniciando Compilador Frontend (Vite HMR en http://localhost:5173)...
start "ST-Web Vite Bundler" cmd /k "npm run dev"

echo.
echo ============================================================================
echo   Plataforma ST-Web se esta ejecutando:
echo   - Aplicacion Web:  http://127.0.0.1:8000
echo   - Vite Dev Server: http://localhost:5173
echo   - Panel Admin:     http://127.0.0.1:8000/admin
echo   - Portal Clientes: http://127.0.0.1:8000/portal
echo ============================================================================
pause
