# Courier & Logistics Management ERP — System Architecture & Phase 1 Guide

## 1. Modular Monolith Structure
- `app/Modules/Identity`: Authentication, failed-login lockout, TOTP 2FA, invitation onboarding, RBAC (`Role`, `Permission`), `UserPolicy`, `RolePolicy`, `AccessScopeService`, `TwoFactorService`, `AuditLogger`, `AuditLog`, `LoginHistory`.
- `app/Modules/Organization`: Multi-company & multi-branch domain (`Company`, `Branch`, `Department`), branch-staff assignments (`branch_users`), isolation policies (`CompanyPolicy`, `BranchPolicy`, `DepartmentPolicy`).
- `app/Modules/Report`: Dashboard aggregation engine (`DashboardQueryService`) and future reporting modules.
- `app/Modules/System`: Typed, cache-backed, optionally encrypted `SettingService` and system configuration UI.
- `app/Modules/Integration`: REST API v1 (`Sanctum`), health checks, and external integration adapters.
- `app/Support`: Exact decimal `Money` calculator (`bcmath`) and `Auditable` model observer trait.

## 2. Environment & Database Notes
- **Local Runtime**: PHP `8.2.12`, Laravel `12.x`, MariaDB `10.4.32` (database: `courier_erp`, `'strict' => true`).
- **Frontend**: Static Bootstrap `5.3.3`, Bootstrap Icons `1.11.3`, Chart.js `4.4.7` under `public/assets/vendor/` with unified layout `resources/views/layouts/app.blade.php`.
- **Automated Tests**: PHPUnit running against isolated in-memory SQLite (`phpunit.xml`).

## 3. Initial Seeded Accounts (Local Development Only)
- **Super Admin**: `superadmin@couriererp.local` / `Admin@123456`
- **Dhaka Branch Manager**: `dhaka.manager@couriererp.local` / `Manager@123456`
- **Chattogram Branch Manager**: `ctg.manager@couriererp.local` / `Manager@123456`
- **Dhaka Delivery Rider**: `rider.dhaka@couriererp.local` / `Rider@123456`

> Rotate or disable seeded demo accounts before deploying to production.
