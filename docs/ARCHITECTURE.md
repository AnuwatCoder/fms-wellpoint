# System Architecture

## Architectural style

FMS WellPoint is a modular Laravel monolith. This keeps authentication, authorization, transactions, auditability and deployment simple while preserving clear service boundaries for later extraction if scale requires it.

```mermaid
flowchart LR
    Browser[Responsive Web / PWA] --> Web[Laravel Web + Livewire]
    Web --> Auth[Fortify + Spatie Permission]
    Web --> Actions[Actions / Form Requests / Policies]
    Actions --> Services[Domain Services]
    Services --> Models[Eloquent Models]
    Models --> PG[(PostgreSQL)]
    Services --> Queue[(Database Queue)]
    Services --> Private[Private Evidence Storage]
    Queue --> Notify[Notifications / Reports / OCR Jobs]
    Browser -. Phase 3 .-> IndexedDB[(IndexedDB Pending Sessions)]
```

## Layers

| Layer | Responsibility |
|---|---|
| Blade + Livewire + Alpine | Accessible UI state, form interaction, progressive enhancement; no database queries in templates |
| Routes + middleware | Authentication, verified-email requirement, throttling and role/permission boundaries |
| Form Requests + Policies | Server-side validation and per-record authorization |
| Actions | One focused write operation, such as approving evidence or redeeming a reward |
| Services | Reusable domain rules and transaction orchestration |
| Models | Relationships, casts and query scopes; no HTTP concerns |
| Jobs + Listeners | Durable OCR, reports, notification delivery and recalculation |
| PostgreSQL | Constraints, unique idempotency keys, foreign keys, row locks, JSONB configuration and immutable ledgers |

## Planned domain services

- `StepCounterService`: validates and aggregates foreground walking sessions.
- `StepEvidenceService`: private evidence storage, hashes, OCR result intake and review workflow.
- `PointCalculationService`: resolves effective point rules for a Bangkok activity date.
- `PointWalletService`: appends ledger transactions and updates wallets inside one database transaction.
- `ChallengeService`: enrollment and progress calculation.
- `AchievementService`: badge rule evaluation.
- `FraudDetectionService`: risk signals and manual-review routing; never claims 100% fraud prevention.
- `RewardService`: row-locked stock and point redemption.
- `NotificationService`: preferences, in-app and supported Web Push channels.
- `ReportService`: permission-aware aggregate export without exposing individual health data.

These classes are intentionally introduced with the module that needs them. Phase 1 does not contain empty service placeholders.

## Transaction boundaries

1. Evidence approval, daily-step aggregation and point adjustment use database transactions and idempotency keys.
2. Point balances are never edited without an append-only `point_transactions` row.
3. Reward redemption locks both wallet and reward rows (`lockForUpdate`) before checking point and stock balances.
4. Reprocessing creates a delta transaction or reversal; it never mutates historical transaction amounts.
5. High-risk evidence remains pending for an authorized administrator.

## Time and locale

- Database timestamps are UTC.
- `config('app.timezone')` remains UTC.
- User-facing dates and the `activity_date` business boundary use `config('wellpoint.display_timezone')`, defaulting to `Asia/Bangkok`.
- Thai is the primary locale; English may be added later as a fallback catalogue.

## Security boundaries

- Fortify supplies password reset, email verification, TOTP 2FA, Passkey and login throttling.
- Suspended/inactive accounts cannot authenticate.
- Spatie permissions provide capability checks; Super Admin has an explicit Gate bypass.
- Evidence stays outside the public web root and is later served only by short-lived signed responses.
- SHA-256 detects exact duplicate files; perceptual hashes only raise a risk signal.
- Blade escaping, CSRF middleware, Eloquent parameter binding and server-side validation remain mandatory.
- Audit records capture actor, request, changed fields and target; logs must not store secrets or full evidence content.
- Service workers must never cache authenticated API responses, admin pages or personal health content.
