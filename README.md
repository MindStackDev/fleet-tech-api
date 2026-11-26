# Fleet Tech API (Backend Laravel)

API RESTful de gestión de operaciones de patio, flota vehicular, inspecciones pre-uso, defectos, hardware telemático (GPS, SIMs, sensores, MDVR), dotación de herramientas y cierre de turno con reporte por correo.

Actúa como núcleo central para la aplicación móvil ([`fleet-tech-mobile`](../fleet-tech-mobile)) y el panel administrativo web ([`fleet-tech-web`](../fleet-tech-web)).

---

## Stack Tecnológico

| Componente | Tecnología | Detalle |
| :--- | :--- | :--- |
| **Lenguaje** | PHP 8.3+ | Tipado estricto (`declare(strict_types=1);`) |
| **Framework** | Laravel 12 | API RESTful v1 (`/api/v1`) |
| **Base de Datos** | PostgreSQL / SQLite | Eloquent ORM + columnas JSON (`specs`, `summary_payload`) |
| **Autenticación** | Laravel Sanctum | Bearer Tokens para móvil y web |
| **Tiempo Real** | Laravel Reverb | WebSockets para defectos, stock de hardware y relevos |
| **Correo** | Laravel Mail (SMTP) | Plantilla Blade (`ShiftSummaryMail`) compatible con Mailtrap / Gmail SMTP |

---

## Estructura Real del Proyecto

```text
fleet-tech-api/
├── app/
│   ├── Enums/                    # DefectSeverity, DefectStatus, InspectionStatus, ShiftType, UserRole, VehicleStatus
│   ├── Events/                   # DefectReported, HardwareStockUpdated, ToolHandoverCreated, etc.
│   ├── Http/Controllers/Api/V1/
│   │   ├── Admin/                # AdminDashboardController, AdminOperatorController, DniLookupController
│   │   ├── Auth/                 # AuthController
│   │   ├── Checklists/           # TemplateController
│   │   ├── Defects/              # DefectController
│   │   ├── Fleet/                # VehicleController, VehicleTypeController, TelematicsController, PlateLookupController
│   │   ├── Inspections/          # InspectionController
│   │   ├── Shifts/               # ShiftReportController (cierre de turno, historial y envío de correo)
│   │   └── Tools/                # ToolController (inventario, asignación, my-kit y actas de relevo)
│   ├── Mail/                     # ShiftSummaryMail
│   └── Models/                   # Vehicle, Inspection, Defect, Tool, ToolAssignment, ToolHandover, ShiftReport, User, Company
├── database/migrations/          # Esquema completo incluyendo tools_and_handovers y shift_reports
├── resources/views/emails/       # shift_summary.blade.php
├── routes/api.php                # Rutas API v1
└── tests/Feature/Api/V1/         # Pruebas automatizadas (incluye ShiftReportApiTest)
```

---

## Endpoints Principales (`/api/v1`)

* **Autenticación:** `POST /auth/login`, `GET /auth/me`, `POST /auth/logout`
* **Flota y Telemática:**
  * `GET /vehicles`, `POST /vehicles`, `PUT /vehicles/{id}`, `PATCH /vehicles/{id}/status`
  * `GET /telematics`, `GET /telematics/stock`, `POST /telematics/stock`, `POST /telematics/{vehicleId}/assign`, `POST /telematics/{vehicleId}/ping`
* **Inspecciones y Defectos:**
  * `GET /checklist-templates`, `GET /inspections`, `POST /inspections`
  * `GET /defects`, `PATCH /defects/{id}/resolve`
* **Herramientas y Relevo de Guardia:**
  * `GET /tools`, `POST /tools`, `POST /tools/{id}/assign`
  * `GET /tools/my-kit`, `POST /tools/shift-handover`, `GET /tools/handovers`
* **Cierre de Turno y Reportes por Correo:**
  * `GET /shifts/preview` (resumen consolidado del turno actual + receptores disponibles)
  * `POST /shifts/close` (guarda `ShiftReport` y envía `ShiftSummaryMail`)
  * `GET /shifts/reports` y `GET /shifts/latest` (historial para el turno entrante)
* **Administración (`role.admin`):**
  * `GET /admin/daily-activity`, CRUD `/admin/operators`, lookups `/admin/dni-lookup/{dni}` y `/admin/plate-lookup/{plate}`

---

## Puesta en Marcha Local

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php -S 127.0.0.1:8000 router.php
```

### Configuración de Correo (Gratis)
En `.env` puedes usar **Mailtrap Sandbox** (pruebas) o **Gmail SMTP** (envío real con Contraseña de Aplicación), tal como está documentado en `.env.example`.

### Pruebas
```bash
php artisan test
```
