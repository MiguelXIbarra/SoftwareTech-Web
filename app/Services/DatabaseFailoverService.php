<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DatabaseFailoverService
{
    const CACHE_KEY = 'db_remote_available';
    const CACHE_TTL_ONLINE = 300; // 5 minutos cuando est├í online
    const CACHE_TTL_OFFLINE = 30; // 30 segundos cuando est├í offline para reintentar r├ípido

    /**
     * Determina y aplica la conexi├│n de base de datos activa.
     */
    public static function ensureConnection(): string
    {
        // En pruebas automatizadas (PHPUnit/SQLite en memoria) nunca sobrescribir la conexión de prueba
        if (app()->environment('testing') || Config::get('database.default') === 'sqlite') {
            return Config::get('database.default', 'sqlite');
        }

        // Si no está habilitado el failover, usar la conexión configurada por defecto
        if (!env('DB_FAILOVER_ENABLED', true)) {
            return Config::get('database.default', 'pgsql');
        }

        $preferred = env('DB_CONNECTION', 'pgsql');
        $fallback = env('DB_LOCAL_CONNECTION', 'mysql_local');

        // Si la conexi├│n preferida ya es local, no hay nada que conmutar
        if ($preferred === $fallback || $preferred === 'mysql' || $preferred === 'mysql_local') {
            Config::set('database.default', $fallback);
            return $fallback;
        }

        if (self::isRemoteAvailable()) {
            Config::set('database.default', $preferred);
            return $preferred;
        }

        // Conmutar a local MySQL
        Config::set('database.default', $fallback);
        DB::purge($preferred);

        return $fallback;
    }

    /**
     * Verifica si la base de datos remota (Supabase) est├í disponible.
     * Utiliza cach├® en memoria/archivo para no ralentizar cada petici├│n HTTP.
     */
    public static function isRemoteAvailable(bool $forceCheck = false): bool
    {
        if (!$forceCheck) {
            try {
                $cached = cache()->get(self::CACHE_KEY);
                if ($cached !== null) {
                    return (bool) $cached;
                }
            } catch (\Throwable $e) {
                // Si la cach├® falla (ej. si est├í en DB y a├║n no conecta), continuar con el chequeo directo
            }
        }

        $isAvailable = self::testRemoteConnection();

        try {
            $ttl = $isAvailable ? self::CACHE_TTL_ONLINE : self::CACHE_TTL_OFFLINE;
            cache()->put(self::CACHE_KEY, $isAvailable, now()->addSeconds($ttl));
        } catch (\Throwable $e) {
            // Ignorar errores de escritura de cach├®
        }

        return $isAvailable;
    }

    /**
     * Prueba r├ípida de conexi├│n f├¡sica hacia el host remoto.
     */
    protected static function testRemoteConnection(): bool
    {
        $dbUrl = env('DB_URL', '');
        $host = env('DB_HOST', '');
        $port = (int) env('DB_PORT', 5432);

        if ($dbUrl) {
            $parsed = parse_url($dbUrl);
            $host = $parsed['host'] ?? $host;
            $port = (int) ($parsed['port'] ?? $port);
        }

        if (empty($host)) {
            return false;
        }

        // 1. Verificaci├│n r├ípida de resoluci├│n DNS con timeout
        $ip = @gethostbyname($host);
        if ($ip === $host && !filter_var($host, FILTER_VALIDATE_IP)) {
            // No se pudo resolver el nombre DNS (sin internet o host inexistente)
            return false;
        }

        // 2. Verificaci├│n de socket TCP (timeout 1 segundo)
        $connection = @fsockopen($host, $port, $errno, $errstr, 1.0);
        if (!$connection) {
            return false;
        }
        fclose($connection);

        // 3. Verificaci├│n de autenticaci├│n PDO real
        try {
            DB::connection('pgsql')->getPdo();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Fuerza la limpieza de cach├® de estado para reevaluar la conexi├│n en el pr├│ximo request.
     */
    public static function clearCache(): void
    {
        try {
            cache()->forget(self::CACHE_KEY);
        } catch (\Throwable $e) {
            //
        }
    }
}
