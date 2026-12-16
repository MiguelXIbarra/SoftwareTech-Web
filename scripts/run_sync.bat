@echo off
TITLE Software Technologies - Sincronizacion de Base de Datos
COLOR 0E

echo ============================================================================
echo   SOFTWARE TECHNOLOGIES - SINCRONIZACION DE BASE DE DATOS
echo ============================================================================
echo.
echo Sincronizando bases de datos SoftwareTech...
echo Nota: Recuerda tener tu motor de respaldo local encendido si aplica failover.
echo.

cd /d "%~dp0.."
php artisan db:sync

echo.
pause
