# FMS WellPoint

Smart Health Bank สำหรับโครงการส่งเสริมสุขภาวะของบุคลากรคณะวิทยาการจัดการ มหาวิทยาลัยสงขลานครินทร์ ประจำปี พ.ศ. 2570

พัฒนาถึง **Phase 6.3** เพิ่ม [ผู้ช่วยผู้ดูแลระบบ](docs/PHASE_6_3.md) สำหรับตรวจหลักฐาน ร่างหมายเหตุ และเขียนคำเชิญร่วมกิจกรรมหรือภารกิจ ผู้ดูแลตรวจและบันทึกเองทุกครั้ง

**AI Smart OCR** ที่ [หน้าส่งหลักฐานก้าว](docs/USER_MANUAL.md#บันทึกก้าว) ให้สมาชิกเลือกส่งเฉพาะภาพครอปไปอ่านวันที่และยอดก้าว แล้วเทียบกับ OCR บนอุปกรณ์ก่อนกรอกข้อมูล ดู [วิธีตั้งค่าและทดสอบ](docs/PHASE_6_1.md#ai-smart-ocr)

สมาชิกใช้ [ผู้ช่วยการเดิน](docs/PHASE_6_2.md) เพื่อดูแนวโน้มก้าว ตั้งเป้าหมาย เลือกกิจกรรม และขอคำแนะนำจาก AI เมื่อยินยอม ดู [การตั้งค่า AI สำหรับ Super Admin](docs/PHASE_6_1.md)

สมาชิกบันทึกก้าว ส่งหลักฐาน เข้าร่วมกิจกรรมและภารกิจ สะสม WellPoint รับเหรียญ และแลกรางวัลได้ ดู [การตั้งค่า Phase 4](docs/PHASE_4.md) สำหรับเมนูผู้ดูแล การตั้งค่า Web Push และการตรวจสอบธุรกรรม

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

## ข้อมูลทดสอบ

เปิดเดโมแบบแยกฐาน SQLite ด้วย `sh scripts/demo.sh` แล้วเข้า [หน้าล็อกอิน](http://127.0.0.1:8294/login) ใช้ `staff@demo.test`, `admin@demo.test` หรือ `super@demo.test` กับรหัสผ่านที่สุ่มให้ครั้งแรก

สำหรับฐานทดสอบที่ migrate แล้ว ใช้ `php artisan db:seed --class=DemoSeeder` โดยตรง ดู [บัญชีและวิธีทดสอบแต่ละฟังก์ชัน](docs/DEMO.md)

## Verification

```powershell
php artisan test --compact
vendor/bin/pint --test --format agent
php vendor/bin/phpstan analyse --no-progress --memory-limit=1G
npm run build
composer audit
npm run test:js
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

## ก่อนเปิดใช้งานจริง

ดู [ผลทดสอบและรายการรอยืนยัน Phase 5](docs/PHASE_5.md) ก่อนเปิดบริการ ยังต้องทดสอบอุปกรณ์จริง ประเมินความปลอดภัย ทบทวนนโยบายข้อมูลและซ้อมบน staging

- [คู่มือสมาชิก](docs/USER_MANUAL.md)
- [คู่มือผู้ดูแล](docs/ADMIN_MANUAL.md)
- [การเปิดบริการ เฝ้าระวัง กู้คืน และรับเหตุ](docs/OPERATIONS.md)
