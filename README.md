# FMS WellPoint

Smart Health Bank สำหรับโครงการส่งเสริมสุขภาวะของบุคลากรคณะวิทยาการจัดการ มหาวิทยาลัยสงขลานครินทร์ ประจำปี พ.ศ. 2570

ขณะนี้โครงการเสร็จสิ้น **Phase 1: Foundation** แล้ว: Laravel/Livewire foundation, authentication, PostgreSQL schema, role-based access control, seed configuration และ responsive Thai UI. ฟีเจอร์สุขภาพและ PWA อยู่ใน Phase ถัดไปและยังไม่เปิดใช้งาน

## Technology

- PHP 8.4, Laravel 13
- Livewire 4, Flux UI 2, Tailwind CSS 4
- Laravel Fortify authentication พร้อม email verification, 2FA และ Passkey
- Spatie Laravel Permission 8
- PostgreSQL สำหรับ production; SQLite in-memory สำหรับ automated tests
- Vite Plus และ npm

## Quick start

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
npm install
npm run build
php artisan migrate --seed
composer run dev
```

ตั้งค่า `DB_*` ใน `.env` ให้ชี้ไปยัง PostgreSQL ก่อน migrate. ระบบจะไม่สร้างผู้ใช้จำลองใน production. หากต้องการ bootstrap Super Admin ให้กำหนด `FMS_SUPER_ADMIN_EMAIL` และ `FMS_SUPER_ADMIN_PASSWORD` (อย่างน้อย 12 ตัวอักษร) ก่อน `migrate --seed` แล้วนำค่า password ออกจาก environment หลังดำเนินการสำเร็จ

เปิดแอปที่ `http://localhost:8000` เมื่อใช้ `composer run dev`

## Verification

```powershell
php artisan test --compact
vendor/bin/pint --format agent
php vendor/bin/phpstan analyse --no-progress --memory-limit=1G
npm run build
composer audit
npm audit --audit-level=high
```

## Design and delivery documents

- [System architecture](docs/ARCHITECTURE.md)
- [ER diagram](docs/ER_DIAGRAM.md)
- [Database schema](docs/DATABASE_SCHEMA.md)
- [Project structure](docs/PROJECT_STRUCTURE.md)
- [Implementation roadmap](docs/ROADMAP.md)
- [UI/UX specification](docs/UI_UX_SPEC.md)
- [Installation guide](docs/INSTALLATION.md)
- [Phase 1 delivery report](docs/PHASE_1.md)

## Current boundary

Phase 1 does **not** include PWA installation, personal health dashboard data, step evidence upload/OCR, WellPoint calculation, leaderboard, live sensor counting, IndexedDB sync, challenges, badges, rewards, notifications, or admin reporting. The schema anticipates those modules, but their business services and user interfaces will be implemented and tested phase by phase.
