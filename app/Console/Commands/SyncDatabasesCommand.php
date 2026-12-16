<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

class SyncDatabasesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:sync 
                            {--direction=both : Direcci├│n de sincronizaci├│n: both, push, pull}
                            {--silent : No emitir salida en consola (├║til para tareas programadas)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sincroniza datos bidireccionalmente entre Supabase (PostgreSQL) y MySQL local';

    /**
     * Lista de tablas a sincronizar en orden de dependencias de clave for├ínea.
     */
    protected array $tables = [
        'users',
        'projects',
        'milestones',
        'lab_posts',
        'payments',
        'emails',
        'assets',
        'team_corporation',
        'project_user',
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $direction = strtolower($this->option('direction') ?? 'both');
        $silent = (bool) $this->option('silent');

        if (!$silent) {
            $this->info("=== Iniciando sincronizaci├│n de bases de datos ({$direction}) ===");
        }

        $localConn = env('DB_LOCAL_CONNECTION', 'mysql_local');
        $remoteConn = env('DB_CONNECTION', 'pgsql');

        // 1. Verificar conexi├│n a MySQL local
        try {
            DB::connection($localConn)->getPdo();
        } catch (\Throwable $e) {
            $msg = "Error: No se pudo conectar a la base de datos local ({$localConn}): " . $e->getMessage();
            Log::error("[DB Sync] " . $msg);
            if (!$silent) $this->error($msg);
            return 1;
        }

        // 2. Verificar conexi├│n a Supabase (PostgreSQL)
        try {
            DB::connection($remoteConn)->getPdo();
        } catch (\Throwable $e) {
            $msg = "Aviso: No se puede conectar a Supabase ({$remoteConn}). El servidor no tiene internet o el proyecto en la nube est├í pausado. Sincronizaci├│n omitida.";
            Log::warning("[DB Sync] " . $msg);
            if (!$silent) $this->warn($msg);
            // Salimos con 0 para no romper el programador de tareas peri├│dico
            return 0;
        }

        if (!$silent) {
            $this->info("Ô£ô Conexiones establecidas: [Local: {$localConn}] <---> [Remoto: {$remoteConn}]");
        }

        // Desactivar temporalmente revisi├│n de claves for├íneas en local
        try {
            DB::connection($localConn)->statement('SET FOREIGN_KEY_CHECKS=0;');
        } catch (\Throwable $e) {
            // Ignorar si el driver no lo soporta
        }

        $summary = [];

        foreach ($this->tables as $table) {
            try {
                $stats = $this->syncTable($table, $localConn, $remoteConn, $direction);
                $summary[] = array_merge(['table' => $table], $stats);
            } catch (\Throwable $e) {
                Log::error("[DB Sync] Error en tabla {$table}: " . $e->getMessage());
                if (!$silent) {
                    $this->error("Error al sincronizar {$table}: " . $e->getMessage());
                }
                $summary[] = [
                    'table' => $table,
                    'pulled' => 0,
                    'pushed' => 0,
                    'updated_local' => 0,
                    'updated_remote' => 0,
                    'status' => 'Error: ' . substr($e->getMessage(), 0, 30) . '...'
                ];
            }
        }

        // Reactivar claves for├íneas en local
        try {
            DB::connection($localConn)->statement('SET FOREIGN_KEY_CHECKS=1;');
        } catch (\Throwable $e) {
            //
        }

        if (!$silent) {
            $this->table(
                ['Tabla', 'Bajados (Local)', 'Subidos (Remoto)', 'Act. Local', 'Act. Remoto', 'Estado'],
                array_map(function ($row) {
                    return [
                        $row['table'],
                        $row['pulled'] ?? 0,
                        $row['pushed'] ?? 0,
                        $row['updated_local'] ?? 0,
                        $row['updated_remote'] ?? 0,
                        $row['status'] ?? 'OK',
                    ];
                }, $summary)
            );
            $this->info("Ô£ô Proceso de sincronizaci├│n finalizado exitosamente.");
        }

        Log::info("[DB Sync] Sincronizaci├│n completada con ├®xito.");
        return 0;
    }

    /**
     * Sincroniza una tabla espec├¡fica entre las dos conexiones.
     */
    protected function syncTable(string $table, string $localConn, string $remoteConn, string $direction): array
    {
        $stats = [
            'pulled' => 0,
            'pushed' => 0,
            'updated_local' => 0,
            'updated_remote' => 0,
            'status' => 'OK',
        ];

        // Obtener clave primaria (por defecto 'id')
        $primaryKey = 'id';

        // Columnas disponibles en cada conexión para evitar errores de columnas inexistentes
        $localColumns = array_flip(Schema::connection($localConn)->getColumnListing($table));
        $remoteColumns = array_flip(Schema::connection($remoteConn)->getColumnListing($table));

        // Obtener todos los registros de ambas bases
        $localRows = DB::connection($localConn)->table($table)->get()->keyBy($primaryKey);
        $remoteRows = DB::connection($remoteConn)->table($table)->get()->keyBy($primaryKey);

        $allowPull = ($direction === 'both' || $direction === 'pull');
        $allowPush = ($direction === 'both' || $direction === 'push');

        // 1. Identificar registros que están en Remoto pero NO en Local (Bajar a Local)
        if ($allowPull) {
            foreach ($remoteRows as $id => $remoteRow) {
                if (!$localRows->has($id)) {
                    $insertData = (array) $remoteRow;
                    $this->sanitizeRowForMySQL($insertData, $table);
                    $insertData = array_intersect_key($insertData, $localColumns);
                    DB::connection($localConn)->table($table)->insert($insertData);
                    $stats['pulled']++;
                }
            }
        }

        // 2. Identificar registros que están en Local pero NO en Remoto (Subir a Remoto)
        if ($allowPush) {
            foreach ($localRows as $id => $localRow) {
                if (!$remoteRows->has($id)) {
                    $insertData = (array) $localRow;
                    $this->sanitizeRowForPostgres($insertData, $table);
                    $insertData = array_intersect_key($insertData, $remoteColumns);
                    DB::connection($remoteConn)->table($table)->insert($insertData);
                    $stats['pushed']++;
                }
            }
        }

        // 3. Comparar registros presentes en AMBOS (Resolver por updated_at)
        foreach ($localRows as $id => $localRow) {
            if ($remoteRows->has($id)) {
                $remoteRow = $remoteRows->get($id);

                $localUpdatedAt = isset($localRow->updated_at) ? Carbon::parse($localRow->updated_at) : null;
                $remoteUpdatedAt = isset($remoteRow->updated_at) ? Carbon::parse($remoteRow->updated_at) : null;

                if ($localUpdatedAt && $remoteUpdatedAt) {
                    // Remoto es más nuevo -> actualizar Local
                    if ($remoteUpdatedAt->greaterThan($localUpdatedAt) && $allowPull) {
                        $updateData = (array) $remoteRow;
                        unset($updateData[$primaryKey]);
                        $this->sanitizeRowForMySQL($updateData, $table);
                        $updateData = array_intersect_key($updateData, $localColumns);
                        DB::connection($localConn)->table($table)->where($primaryKey, $id)->update($updateData);
                        $stats['updated_local']++;
                    }
                    // Local es más nuevo -> actualizar Remoto
                    elseif ($localUpdatedAt->greaterThan($remoteUpdatedAt) && $allowPush) {
                        $updateData = (array) $localRow;
                        unset($updateData[$primaryKey]);
                        $this->sanitizeRowForPostgres($updateData, $table);
                        $updateData = array_intersect_key($updateData, $remoteColumns);
                        DB::connection($remoteConn)->table($table)->where($primaryKey, $id)->update($updateData);
                        $stats['updated_remote']++;
                    }
                }
            }
        }

        // Si se subieron registros a PostgreSQL, sincronizar la secuencia autoincremental de Postgres
        if ($stats['pushed'] > 0) {
            try {
                DB::connection($remoteConn)->statement(
                    "SELECT setval(pg_get_serial_sequence('{$table}', 'id'), coalesce((SELECT MAX(id) FROM {$table}), 1));"
                );
            } catch (\Throwable $e) {
                // Si la tabla no tiene secuencia serial estándar (ej. pivot), ignorar
            }
        }

        return $stats;
    }

    /**
     * Ajusta tipos de datos específicos de PostgreSQL a MySQL.
     */
    protected function sanitizeRowForMySQL(array &$data, string $table = ''): void
    {
        foreach ($data as $key => $value) {
            if (is_bool($value)) {
                $data[$key] = $value ? 1 : 0;
            }
        }
    }

    /**
     * Ajusta tipos de datos específicos de MySQL a PostgreSQL.
     */
    protected function sanitizeRowForPostgres(array &$data, string $table = ''): void
    {
        foreach ($data as $key => $value) {
            // Manejo de valores vacíos o tipos numéricos
            if ($value === '') {
                $data[$key] = null;
            }
        }

        // Normalización de check constraints conocidos en PostgreSQL
        if ($table === 'project_user' && isset($data['importancia'])) {
            $map = [
                'critico' => 'Crítica',
                'critica' => 'Crítica',
                'crítica' => 'Crítica',
                'alta' => 'Alta',
                'alto' => 'Alta',
                'media' => 'Media',
                'medio' => 'Media',
                'baja' => 'Baja',
                'bajo' => 'Baja',
            ];
            $norm = mb_strtolower(trim((string) $data['importancia']));
            if (isset($map[$norm])) {
                $data['importancia'] = $map[$norm];
            }
        }
    }
}
