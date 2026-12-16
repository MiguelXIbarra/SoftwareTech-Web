# Plataforma Central ST-Web (`SoftwareTech-Web`)

**Software Technologies • Ingeniería de Software & Ciberseguridad Defensiva**

Plataforma web corporativa y portal operativo B2B de **Software Technologies**, construida sobre **Laravel 12 (PHP 8.2+)**, **Blade + Tailwind CSS + Vite**, con consola administrativa interna, portal de clientes por hitos (esquema **50/50**), pasarelas de pago (**Stripe**, **PayPal** y **SPEI**), autenticación **2FA TOTP (RFC 6238)**, sincronización bidireccional con **ClickUp** y soporte de failover de base de datos.

---

## 🏛️ Arquitectura por Capas

* **Rutas Modulares (`routes/`):**
  * `web.php`: Landing corporativa, captación de leads, avisos legales (LFPDPPP) y descargas autenticadas.
  * `auth.php`: Login con bloqueo anti-fuerza bruta, desafío 2FA TOTP y activación por token con expiración.
  * `portal.php`: Portal privado para clientes B2B (`dashboard`, revisión/aprobación de hitos, pagos y configuración).
  * `admin.php`: Consola operativa (`/console/*`) con RBAC (`superadmin`, `admin`, `empleado`).
  * `webhooks.php`: Endpoints firmados para Stripe, PayPal y ClickUp.
* **Controladores HTTP (`app/Http/Controllers/`):**
  * `Admin/` (`AdminDashboardController`, `AdminProjectController`, `AdminTeamController`, `AdminClientController`, `AdminSettingsController`, `ClickUpSyncController`)
  * `Portal/` (`PortalDashboardController`, `PortalSettingsController`, `MilestoneReviewController`)
  * `Auth/` (`LoginController`, `ActivationController`)
  * `Webhook/` (`ClickUpWebhookController`, `PaymentWebhookController`)
  * Generales (`HomeController`, `AssetController`, `PaymentController`)
* **Validación (`app/Http/Requests/`):** `ContactRequest`, `StoreProjectRequest`, `UpdateProjectRequest`, `StoreTeamMemberRequest`, `UpdateTeamMemberRequest`, `UpdateProfileRequest`, `UpdatePasswordRequest`.
* **Servicios de Negocio (`app/Services/`):** `ProjectMilestoneService`, `PaymentGatewayService`, `ClickUpService`, `NotificationService`, `TwoFactorService`, `DatabaseFailoverService`, `FileService`.
* **Modelos y Seguridad (`app/Models/`, `app/Casts/`, `app/Policies/`):** `User`, `Project`, `Milestone`, `Payment`, `Asset` (con hash SHA-256), `Lead`, `ActivityLog`, `WebhookLog`, `Email`, `TeamCorporation`, `LabPost`, cast `SafeEncrypted` y `ProjectPolicy`.

---

## 🚀 Puesta en Marcha Local

1. Copia `.env.example` a `.env` y configura tus credenciales (base de datos, Stripe, PayPal, ClickUp, SMTP y `WHATSAPP_NUMBER`).
2. Instala dependencias y ejecuta migraciones:
   ```bash
   composer install
   npm install
   php artisan key:generate
   php artisan migrate
   ```
3. Inicia desarrollo con el lanzador unificado [`run_dev.bat`](file:///C:/Software%20Technologies/Desarrollo%20de%20Software%20Corporativo/SoftwareTech-Web/run_dev.bat) (o [`run_st_web.bat`](file:///C:/Software%20Technologies/run_st_web.bat) en la raíz corporativa):
   * **Backend Laravel:** `http://127.0.0.1:8000`
   * **Vite HMR:** `http://localhost:5173`
   * **Consola Admin:** `http://127.0.0.1:8000/console/dashboard`
   * **Portal Clientes:** `http://127.0.0.1:8000/portal/dashboard`

---

## 🧪 Pruebas Automatizadas

La suite de pruebas (`phpunit.xml`) ejecuta sobre SQLite en memoria (`:memory:`):

```bash
php artisan test
```

Incluye cobertura de control de acceso RBAC, bloqueo anti-fuerza bruta, expiración de activación, verificación HMAC de webhooks (ClickUp y Stripe), 2FA TOTP, idempotencia de pagos y registro de activos SHA-256.

---

## 🔄 Scripts de Operación y Sincronización (`scripts/`)

* [`scripts/run_sync.bat`](file:///C:/Software%20Technologies/Desarrollo%20de%20Software%20Corporativo/SoftwareTech-Web/scripts/run_sync.bat): Ejecuta `php artisan db:sync`.
* [`scripts/sync_scheduler.vbs`](file:///C:/Software%20Technologies/Desarrollo%20de%20Software%20Corporativo/SoftwareTech-Web/scripts/sync_scheduler.vbs): Ejecuta `php artisan schedule:run` en segundo plano para el Programador de Tareas de Windows.
