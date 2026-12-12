# Installation Guide

## Requirements

- PHP 8.3–8.5 with Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, PCRE, PDO, Session, Tokenizer and XML
- Composer 2
- Node.js 24 LTS-compatible runtime and npm
- PostgreSQL 15 or newer recommended
- HTTPS for production sensor, service worker, push and Passkey features

## Local installation

```powershell
git clone <repository-url> fms-wellpoint
Set-Location fms-wellpoint
composer install
Copy-Item .env.example .env
php artisan key:generate
npm ci
npm run build
```

Create a UTF-8 PostgreSQL database and a least-privilege application role, then set:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=fms_wellpoint
DB_USERNAME=<application-role>
DB_PASSWORD=<secret-from-secret-store>
```

Do not commit `.env`.

## First migration and roles

```powershell
php artisan migrate --seed
```

The seeders create roles, permissions, WellPoint tiers and non-secret settings only. They do not create demo members.

To create the first Super Admin during a controlled bootstrap window:

```dotenv
FMS_SUPER_ADMIN_NAME="ผู้ดูแลระบบสูงสุด"
FMS_SUPER_ADMIN_EMAIL=admin@example.org
FMS_SUPER_ADMIN_PASSWORD=<temporary-strong-password-at-least-12-characters>
```

Run `php artisan db:seed`, verify login, then remove the password variable from the runtime environment and rotate the account password.

## Development

```powershell
composer run dev
```

The default URL is `http://localhost:8000`. PostgreSQL remains the configured application database; tests override it with isolated SQLite memory storage.

See [Phase 4](PHASE_4.md) to configure Web Push and periodic progress updates.

## Production baseline

```powershell
php artisan migrate --force
php artisan optimize
php artisan queue:work --tries=3 --timeout=60
```

Use a process manager for queue workers, run `php artisan schedule:run` every minute for challenge and badge updates, set `APP_ENV=production`, `APP_DEBUG=false`, a real HTTPS `APP_URL`, encrypted sessions/cookies, private file storage and external backups. Validate PostgreSQL migrations and restore procedures before launch.

Use the [Phase 5 operations checklist](OPERATIONS.md) for release settings, retention, monitoring and rollback. Verify background work after a full five-minute cycle with `php artisan wellpoint:health --production`. Review the [release gates](PHASE_5.md) before accepting traffic.
