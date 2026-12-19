# PostgreSQL Database Schema

## Foundation and identity

| Table | Purpose | Important constraints and indexes |
|---|---|---|
| `users` | Authentication and project membership | unique email/employee number, department FK, account-status check, department/status index |
| `departments` | Organizational hierarchy | unique code, self parent FK, soft delete, active/name index |
| `user_profiles` | Optional presentation/privacy preferences | unique user FK, JSONB notification preferences |
| `roles`, `permissions` and pivots | Spatie RBAC | package composite primary keys and uniqueness |
| `passkeys` | Fortify WebAuthn credentials | owned by user per Fortify migration |
| `sessions`, `password_reset_tokens` | Laravel session and reset support | framework indexes and expiry timestamps |

## Walking and evidence

| Table | Purpose | Important constraints and indexes |
|---|---|---|
| `walking_sessions` | Historical estimates retained after live tracking was retired | unique client UUID, nonnegative metrics, user/start and sync indexes |
| `step_evidences` | Private screenshot/camera evidence and OCR output | unique SHA-256, perceptual-hash index, confidence/risk checks, review-state indexes, soft delete |
| `step_records` | One verified daily aggregate | unique user/activity date, verified steps cannot exceed total, date/ranking index |

`activity_date` and `evidence_date` are business dates in `Asia/Bangkok`; timestamp columns remain UTC.

## Activities and gamification

| Table | Purpose | Important constraints and indexes |
|---|---|---|
| `activity_categories` | Dynamic activity taxonomy | unique slug, soft delete |
| `health_activities` | Admin-configurable activities | unique slug, status/effective-period indexes, JSONB configuration, soft delete |
| `activity_submissions` | Member evidence/check-in workflow | unique idempotency UUID, risk/review indexes, evidence hash index |
| `challenges` | Daily/weekly/monthly/custom challenges | unique slug, valid period check, JSONB rules, soft delete |
| `challenge_participants` | Individual/team/department enrollment | unique challenge/user |
| `challenge_progress` | Period progress snapshots | unique participant/period, percent range check |
| `badges` | Configurable achievements | unique key, JSONB rule configuration, soft delete |
| `user_badges` | Award history | unique user/badge, polymorphic source |

## WellPoint and rewards

| Table | Purpose | Important constraints and indexes |
|---|---|---|
| `point_rules` | Effective-dated dynamic scoring tiers | unique name/effective date, valid value/date ranges, JSONB configuration |
| `point_wallets` | Lockable materialized balance | unique user, unsigned balances, optimistic version field |
| `point_transactions` | Immutable point ledger | unique idempotency UUID, nonzero signed amount, balance-after snapshot, polymorphic source |
| `rewards` | Reward catalogue and stock | unique SKU, positive cost, effective-period indexes, soft delete |
| `reward_redemptions` | Redemption and pickup lifecycle | unique code/idempotency/QR hash, unique point transaction, positive quantity/cost |

Initial step rules effective for 2027 (พ.ศ. 2570): 0–2,999 = 0; 3,000–4,999 = 1; 5,000–6,999 = 2; 7,000–9,999 = 3; 10,000+ = 5, capped at 5 walking points per day.

## Notification, fraud and compliance

| Table | Purpose | Important constraints and indexes |
|---|---|---|
| `notifications` | Laravel database notifications | UUID PK, polymorphic recipient, read index |
| `push_subscriptions` | Per-device Web Push credentials | unique endpoint hash; endpoint and credentials use encrypted casts |
| `fraud_alerts` | Explainable risk flags and review outcome | polymorphic subject, risk/status/date indexes |
| `audit_logs` | Append-only actor/action/change context | polymorphic target, request UUID, actor/event/date indexes, no updated timestamp |
| `consent_records` | Versioned PDPA decisions | unique user/type/document version, document SHA-256 |
| `system_settings` | Non-secret dynamic settings | unique key, JSONB value, public/group index |

## PostgreSQL-specific behavior

- JSONB is used for dynamic rule/configuration payloads.
- Enums compile to constrained values for supported drivers.
- Numeric and cross-column `CHECK` constraints are added on PostgreSQL.
- Wallet and reward services select wallet and reward rows with `FOR UPDATE` inside one transaction.
- Application tests use SQLite in memory for speed; PostgreSQL migration and concurrency tests are required before production release.

## Phase 5 — Evidence lifecycle and privacy requests

| Table | Lifecycle |
|---|---|
| `step_evidences`, `activity_submissions` | Nullable `evidence_removed_at` marks detachment. An index with `reviewed_at` supports retention scans. A detached step file has an empty path and retains its unique SHA-256 for duplicate detection. A detached activity file has a null path and null image hash. |
| `evidence_file_deletions` | Unique private path and creation timestamp. Created atomically with detachment or account deletion. Removed after file cleanup succeeds. |
| `account_deletion_requests` | Indexed by member and resolution time. The member reference is nullable on deletion. Resolution holds a timestamp and external case reference only. |

The migration also indexes member/day/type on point transactions, member/status/challenge on participants, member/activity/status/time on submissions, and lifetime earned points on wallets. See [retention operations](ADMIN_MANUAL.md).

## Phase 6.1 — AI usage

- `ai_usage_days` holds the request count and charged or reserved tokens per project-local date. Admission locks the row for that date.
- `ai_usage_logs` records request metadata, status and reported or reserved token counts. The actor reference becomes null on deletion. See [AI usage and limits](PHASE_6_1.md).
