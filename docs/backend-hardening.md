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

## Scheduling, billing, and the patient directory

- Scope references to doctors, patients, records, and queue items in staff request validation to the active clinic. A two-clinic regression covers the registration boundary. Additional relationship consistency checks are still needed.
- Serialize appointment creation on the doctor row. Compare complete time intervals after normalizing the requested start to UTC. Adjacent appointments remain valid, and the overlap search uses the existing 120-minute maximum.
- Serialize walk-in and online queue allocation on the doctor row and use a single captured date for numbering and positions. Transfer and completion concurrency still need separate coverage.
- Create invoices only during the payment flow. Return 404 when no invoice exists yet, prefer an existing paid invoice, and preserve existing invoice identifiers. New invoice identifiers use the dated prefix with a ULID.
- Lock the invoice before processing payment and reject discounts that exceed the subtotal. Continue generating receipts after committing payment.
- Give reception clinic-scoped patient list, lookup, details, and creation endpoints under the existing queue registration permission. Expose only directory fields. Patient-controlled consent remains separate from reception permissions.
- Require the authenticated patient account to own the patient ID when granting or revoking consent. Consult the grant for cross-clinic records in both list and detail reads.
- Block public self-service attachment to pre-existing patient records until verified linking is implemented. Accept an optional clinic ID at NIK login, and reject ambiguous account matches. Disable Google login until tokens can be verified by a trusted verifier.

## Remaining implementation sequence

1. Enforce the seeded permission matrix and tenant ownership at server boundaries. Correct patient identity, medical-record consent, and disclosure on public endpoints.
2. Make invoice, queue, and appointment writes safe under retries and concurrent requests. Exercise those scenarios against MySQL.
3. Implement the patient endpoints required by reception and align the documented contract with the Laravel routes.
4. Exercise a complete visit against MySQL and Redis in CI. Verify health checks and notification recovery without calling live external providers.
