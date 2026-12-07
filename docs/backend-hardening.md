# Backend hardening decisions

## Clinical writes

- Treat prescription status, stock deductions, and inventory movements as one transaction. Lock the prescription and inventory rows so retrying a completed request cannot deduct stock again.
- Lock inventory rows in drug ID order and use the same row lock for manual adjustments. This preserves movement balances and reduces conflicting lock acquisition.
- Store lab results and complete the order in one transaction. Lock the order before checking its status. Keep the existing HTTP 409 responses for repeated submissions.
- Send pharmacy broadcasts and lab notifications after the database transaction returns so a rolled-back write does not publish a success notification.
- Verify rollback and replay behavior with SQLite fixtures based on the production migrations. Verify row-lock behavior with concurrent requests against MySQL separately.

## API boundaries and readiness

- Apply the existing seeded permission names to every staff operation. Resolve explicit user overrides before role permissions and deny missing permissions or inactive staff accounts.
- Keep the normal health payload on success. Return HTTP 503 and per-service readiness when MySQL or Redis is unavailable.
- Limit the public referral response to verification and routing information. Remove patient names from display polling and queue broadcast snapshots.
- Keep tenant-owned custom roles, delegation rules, patient identity verification, consent lifecycle, and tenant-owned relations as separate work. A route permission alone does not establish object ownership.

## Remaining implementation sequence

1. Enforce the seeded permission matrix and tenant ownership at server boundaries. Correct patient identity, medical-record consent, and disclosure on public endpoints.
2. Make invoice, queue, and appointment writes safe under retries and concurrent requests. Exercise those scenarios against MySQL.
3. Implement the patient endpoints required by reception and align the documented contract with the Laravel routes.
4. Exercise a complete visit against MySQL and Redis in CI. Verify health checks and notification recovery without calling live external providers.
