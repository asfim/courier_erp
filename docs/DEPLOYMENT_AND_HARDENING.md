# Deployment, Security Audit & Operations Checklist

## 1. Environment & Database Hardening
- Set `APP_ENV=production`, `APP_DEBUG=false`, and generate a strong `APP_KEY` via `php artisan key:generate`.
- Keep MariaDB / MySQL `'strict' => true` enabled in [database.php](file:///c:/xampp/htdocs/curiar%20management/config/database.php) to reject silent numeric or string truncation.
- Store external credentials (SMS/WhatsApp gateways, SMTP passwords, S3 keys) strictly inside `.env` or encrypted `settings` table entries.
- Enforce HTTPS / TLS (`APP_URL=https://...`, `SESSION_SECURE_COOKIE=true`) — required by browsers for installing the PWA (`/manifest.webmanifest` + `/sw.js`) and capturing GPS geolocation POD coordinates.

## 2. Queue Worker & Cron Scheduler
- Dispatch webhooks (`DeliverWebhookJob`) asynchronously using `QUEUE_CONNECTION=database` (or Redis) and run a supervised worker:
  `php artisan queue:work --sleep=3 --tries=3 --max-time=3600`
- Schedule automated housekeeping via cron (`* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`).
- Ensure `php artisan config:cache`, `php artisan route:cache`, and `php artisan view:cache` are executed during each release deploy.

## 3. Security Controls Verified
- **Security Response Headers**: [SecurityHeaders.php](file:///c:/xampp/htdocs/curiar%20management/app/Http/Middleware/SecurityHeaders.php) injects `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, and `Permissions-Policy`.
- **RBAC & Tenant Isolation**: 16 system roles, strict `Policy` authorization + `accessibleBy` query scopes, and explicit cross-company scan checks in [ScanService.php](file:///c:/xampp/htdocs/curiar%20management/app/Modules/Parcel/Services/ScanService.php).
- **CSV Formula Injection Protection**: [ReportController.php](file:///c:/xampp/htdocs/curiar%20management/app/Modules/Report/Http/Controllers/ReportController.php) neutralizes cells beginning with `=`, `+`, `-`, `@`, tab, or carriage return during spreadsheet export.
- **API & Webhook Cryptography**: Merchant API secrets use one-way Bcrypt hashes (`Hash::check`); outbound/inbound WooCommerce, Shopify, and CourierERP webhooks verify HMAC-SHA256 signatures via `hash_equals()`.
- **Concurrency & Immutability**: Monetary wallet, COD deposit, settlement, journal, inventory bag/transfer, and return flows wrap mutations inside `DB::transaction()` with `lockForUpdate()`, unique `idempotency_key` keys, and append-only ledger/audit logs.

## 4. Backup & Disaster Recovery
- Run [backup-courier-erp.ps1](file:///c:/xampp/htdocs/curiar%20management/scripts/backup-courier-erp.ps1) daily to snapshot `courier_erp` (`--single-transaction`), `.env`, and `storage/app`.
- **Restore**:
  1. Create clean schema or empty database `courier_erp`.
  2. `C:\xampp\mysql\bin\mysql.exe -u root courier_erp < <backup_dir>\courier_erp_<timestamp>.sql`
  3. Restore `.env` and `storage/app` files and run `php artisan optimize:clear`.
