# Scripts de Operación y Sincronización - Software Technologies

Este directorio almacena las herramientas de automatización y sincronización en segundo plano:

- **`run_sync.bat`**: Ejecuta la sincronización bidireccional entre la base de datos principal y la de respaldo mediante `php artisan db:sync`.
- **`sync_scheduler.vbs`**: Ejecuta el cron/scheduler de Laravel en segundo plano (`php artisan schedule:run`) sin abrir ventanas visibles de consola, ideal para el Programador de Tareas de Windows.
