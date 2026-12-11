# Implementation Roadmap

## Phase 1 — Foundation (complete)

- Laravel 13 + Livewire 4 + Tailwind 4 installation
- PostgreSQL environment and complete domain schema
- Fortify authentication, email verification, password reset, 2FA and Passkey
- Super Admin/Admin/Staff permissions and secure bootstrap path
- Thai mobile-first shell, dark mode and Lucide icon set
- Architecture, ER, schema, folder, UI/UX and installation documentation
- Automated foundation/auth/RBAC tests

Exit gate: migrations run from zero, seeders are idempotent and create no mock users, tests/build/static analysis pass.

## Phase 2 — Minimum Viable Product (implemented)

1. Installable PWA manifest, icons, safe service-worker cache, install/update/network UX.
2. Member dashboard backed only by verified aggregates.
3. Private image upload/crop/preview with MIME, extension, size and dimension validation.
4. Tesseract.js OCR in a worker; user confirmation and confidence capture.
5. SHA-256/perceptual hash signals and admin evidence review.
6. Transactional daily aggregation and WellPoint delta ledger.
7. Individual/department leaderboard with privacy settings.
8. Permission-aware admin metrics and CSV/Excel export.

Exit gate: duplicate/idempotency tests, file security, access-control tests and PostgreSQL transaction tests pass.

Implementation status: application features, SQLite test coverage, production build and static analysis are complete. The same transaction suite must still be run against an isolated PostgreSQL test database before the PostgreSQL-specific exit gate is signed off.

## Phase 3 — Live Step Counter

1. Capability detection and explicit sensor permission UI.
2. Filtered foreground-only step-estimation algorithm with documented accuracy limits.
3. Pause/resume/stop session lifecycle and overlap detection.
4. IndexedDB pending-session store, foreground sync and Background Sync enhancement where supported.
5. Physical Android/iOS device accuracy and lifecycle test matrix.

Exit gate: no simulated production steps, sensor estimates are labelled, hidden/screen-off behavior is safe, sync is idempotent.

## Phase 4 — Activities and gamification

- Dynamic activity/category management
- Photo, QR, step, manual and admin-confirmation evidence modes
- Challenges, progress, badges and achievements
- Row-locked rewards catalogue, redemption ledger and pickup QR
- Notification preferences and in-app/Web Push delivery

Exit gate: challenge/badge/reward concurrency and authorization suites pass.

## Phase 5 — Production readiness

- Threat modelling, penetration/security checks and dependency audit
- PDPA/legal review, retention/deletion workflows and evidence minimization
- PostgreSQL query plans, caches, queues, scheduler and load tests
- Backup/restore drill and deployment hardening
- Real-device PWA matrix, observability and incident runbook
- User manual and administrator manual
