# Phase 2 Delivery Report

## Completed

- Installable PWA manifest, generated 192/512 maskable icons, offline fallback, install prompt, update prompt and online/offline status.
- Safe service worker policy: navigations use network-only with an offline fallback; only build, icon and local OCR assets enter runtime cache. Authenticated HTML and evidence routes are never cached.
- Member dashboard sourced from approved `step_records`, point ledger and private evidence status. No mock health values are rendered.
- Private step-evidence workflow with client-side crop, preview, Thai/English Tesseract.js OCR, OCR confidence and explicit user confirmation.
- Server-side image, MIME, extension, size and dimension validation; evidence files remain on the private local disk and are served through owner/reviewer authorization.
- SHA-256 duplicate prevention plus bounded dHash similarity signals and risk scoring.
- Permission-aware reviewer dashboard, evidence prioritization, approval/rejection notes and immutable audit entries.
- Transactional daily maximum aggregation with user/record/wallet row locks, deterministic idempotency keys and positive WellPoint delta entries.
- Individual and department leaderboards with opt-in, pseudonymous display by default and explicit real-name consent.
- Admin operational metrics and streamed UTF-8 CSV export with filters and spreadsheet-formula escaping.

## Data flow

1. The browser crops the screenshot and runs OCR locally from bundled worker/core/language assets.
2. Livewire uploads the prepared image to temporary storage and submits the confirmed values.
3. The server revalidates the image, computes SHA-256 and perceptual hash, stores it privately and creates a pending evidence record.
4. A reviewer approves or rejects the locked record. Approval updates the daily maximum step record in the same transaction.
5. The point action locks the member and wallet, calculates the active tier and appends only the positive delta to the ledger.
6. Dashboard and leaderboard queries read verified aggregates and ledger totals only.

## Security and privacy controls

- Routes require verified authentication and granular Spatie permissions.
- Cross-user evidence access returns 404; reviewers require `evidences.review`.
- Evidence responses use `private, no-store` and `nosniff` headers.
- Exact file hashes are globally unique, including soft-deleted evidence.
- CSV cells beginning with spreadsheet formula characters are escaped.
- Service worker cache rules exclude private pages and evidence files.
- Leaderboard participation is optional and masked names are deterministic without exposing member identifiers.

## Verification

- PHPUnit: 65 tests passed with 228 assertions, including duplicate submission, idempotent approval, daily point delta, upload validation, private file access, role access, leaderboard privacy, CSV safety, local OCR assets and PWA cache policy.
- Larastan/PHPStan passes at the configured project level with zero errors.
- Production frontend build completes with OCR, cropper and chart dependencies bundled.
- Composer and npm report zero known vulnerability advisories after the Phase 2 dependency installation.

## Remaining production gate

The automated suite currently uses in-memory SQLite. Before deployment, run migrations and the transaction/idempotency suite against an isolated PostgreSQL test database to exercise PostgreSQL check constraints and real row-lock contention. Physical-device PWA/OCR testing and PDPA retention policy review remain part of the production-readiness phase.
