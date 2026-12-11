# ER Diagram

The diagram shows ownership and major cross-module relationships. Spatie pivot tables and framework cache/session/job tables are included in migrations but shortened here for readability.

```mermaid
erDiagram
    DEPARTMENTS ||--o{ DEPARTMENTS : parent_of
    DEPARTMENTS ||--o{ USERS : contains
    USERS ||--o| USER_PROFILES : has
    USERS }o--o{ ROLES : model_has_roles
    ROLES }o--o{ PERMISSIONS : role_has_permissions

    USERS ||--o{ WALKING_SESSIONS : records
    USERS ||--o{ STEP_EVIDENCES : submits
    USERS ||--o{ STEP_RECORDS : aggregates

    ACTIVITY_CATEGORIES ||--o{ HEALTH_ACTIVITIES : classifies
    HEALTH_ACTIVITIES ||--o{ ACTIVITY_SUBMISSIONS : receives
    USERS ||--o{ ACTIVITY_SUBMISSIONS : submits

    CHALLENGES ||--o{ CHALLENGE_PARTICIPANTS : enrolls
    USERS ||--o{ CHALLENGE_PARTICIPANTS : joins
    DEPARTMENTS ||--o{ CHALLENGE_PARTICIPANTS : groups
    CHALLENGE_PARTICIPANTS ||--o{ CHALLENGE_PROGRESS : tracks

    USERS ||--|| POINT_WALLETS : owns
    POINT_WALLETS ||--o{ POINT_TRANSACTIONS : contains
    USERS ||--o{ POINT_TRANSACTIONS : earns_or_spends
    POINT_TRANSACTIONS o|--o{ POINT_TRANSACTIONS : reverses
    POINT_RULES ||..o{ POINT_TRANSACTIONS : determines

    BADGES ||--o{ USER_BADGES : awarded_as
    USERS ||--o{ USER_BADGES : receives

    REWARDS ||--o{ REWARD_REDEMPTIONS : redeemed_as
    USERS ||--o{ REWARD_REDEMPTIONS : makes
    POINT_TRANSACTIONS o|--o| REWARD_REDEMPTIONS : funds

    USERS ||--o{ NOTIFICATIONS : receives
    USERS ||--o{ PUSH_SUBSCRIPTIONS : owns
    USERS ||--o{ FRAUD_ALERTS : flagged_for
    USERS ||--o{ AUDIT_LOGS : acts
    USERS ||--o{ CONSENT_RECORDS : grants
```

## Key integrity decisions

- One `step_records` row per user and Bangkok activity date.
- One active role assignment row per role/model pair through Spatie composite keys.
- Exact evidence hashes and every idempotency key are unique.
- One point wallet per user; every balance mutation references a ledger entry.
- One participant row per challenge/user and one progress row per participant/period.
- One badge award per user/badge unless a later requirement explicitly makes badges repeatable.
- One redemption transaction per redemption and unique hashed QR pickup token.
