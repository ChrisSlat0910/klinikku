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
- Use clinic-owned custom roles and keep the global presets immutable. Migrate a legacy custom role only when its staff assignments identify a single clinic. Unassigned and ambiguous legacy roles require manual review before being reissued. The existing database-wide role-name uniqueness remains in force.
- Require the owner role for role delegation and custom role changes in addition to the corresponding permission. Profile updates cannot change roles. Preserve direct per-user deny precedence.

## Scheduling, billing, and the patient directory

- Scope references to doctors, patients, records, and queue items in staff request validation to the active clinic. A two-clinic regression covers the registration boundary. Additional relationship consistency checks are still needed.
- Serialize appointment creation on the doctor row. Compare complete time intervals after normalizing the requested start to UTC. Adjacent appointments remain valid, and the overlap search uses the existing 120-minute maximum.
- Use each clinic's IANA timezone for business days, display, reporting boundaries, and appointment messages. Existing clinics default to Asia/Jakarta. Derive appointment slots from configured doctor shifts and retain 08:00–17:00 as the fallback until a doctor has active shifts.
- Serialize queue allocation, call, completion, and transfers on the clinic row. Generate new queue numbers across the clinic for each date, preserve identifiers during transfers, and recheck transitions after locking.
- Create invoices only during the payment flow. Return 404 when no invoice exists yet, prefer an existing paid invoice, and preserve existing invoice identifiers. New invoice identifiers use the dated prefix with a ULID.
- Lock the invoice before processing payment and reject discounts that exceed the subtotal. Continue generating receipts after committing payment.
- Give reception clinic-scoped patient list, lookup, details, and creation endpoints under the existing queue registration permission. Expose only directory fields. Patient-controlled consent remains separate from reception permissions.
- Require the authenticated patient account to own the patient ID when granting or revoking consent. Consult the grant for cross-clinic records in both list and detail reads.
- Block public self-service attachment to pre-existing patient records until verified linking is implemented. Accept an optional clinic ID at NIK login, and reject ambiguous account matches. Disable Google login until tokens can be verified by a trusted verifier.
- Derive online queue clinic context from the authenticated patient account and verify token type directly. Staff tokens continue to use the walk-in route.
- Clear the clinic binding after each request. Appointment reminder jobs load their own clinic context from the persisted appointment ID.
- Invalidate public queue state after mutations, rebuild the broadcast snapshot, and count waiting entries from the same queue date. Use an exclusive next-day boundary for report exports.

## Notification delivery and CI

- Persist an event key per clinic, recipient, notification type, and business event. Send provider requests from a unique Laravel queue job and retry transient failures with backoff. Use the standard Laravel failed-job workflow for manual retry.
- Run the Laravel scheduler and queue worker in deployment. The recovery command re-enqueues aged pending events if dispatch was interrupted. It does not automatically retry terminal failures.
- Store provider failures without logging the phone number, message, or provider response. Delivery is at least once if the provider receives a request whose response is lost.
- Add a MySQL migration step and a Redis-backed readiness probe to backend CI, alongside the isolated SQLite regression tests.
- Exercise authenticated reception, queue tracking, payment, and receipt creation in a separate MySQL CI smoke test with external notifications faked.
- Restrict AI inputs to typed operational metrics and appointment date/time. Reject patient names and disable history-based prefill until there is a reviewed clinical data exchange design.

## Verification and follow-up

- Run the clinical visit in CI with separate reception, doctor, pharmacy, and cashier accounts. Create the prescription through the same API used by doctors.
- Run queue allocation, appointment booking, payment, and dispensing in separate worker processes against MySQL. Assert persisted outcomes and the expected conflict for the second booking, payment, and dispensing attempt.
- Reject billing for an unlinked guest visit with HTTP 422 before attempting to insert an invoice. The invoice schema requires a patient record.
- Verify Google Sign-In and assisted account linking in staging before accepting real patient data. Keep Google disabled when `GOOGLE_CLIENT_ID` is empty.
- Align the legacy DOCX endpoint examples with the live router as integrations are implemented. The active reception endpoints are `GET /api/v1/patients`, `GET /api/v1/patients/lookup?nik=…`, `GET /api/v1/patients/{id}`, and `POST /api/v1/patients`. Patients manage their own grant through `PATCH /api/v1/patients/{id}/consent`.

## Prescription authoring and patient identity

- Allow `POST /api/v1/rme/{id}/prescriptions` for staff with `prescription.create` using active, clinic-owned drug IDs. Store item names from the drug catalog at issuance, and leave inventory changes to dispensing.
- Expose a paginated, clinic-scoped drug catalog at `GET /api/v1/rme/prescription-drugs` under the same prescribing permission.
- Require the clinic to confirm identity in person before issuing a claim through `POST /api/v1/patients/{id}/account-claims`. Staff attest through `identity_verified`. Give the code to the verified patient privately. It expires after 15 minutes, is stored as a hash, and can be redeemed once through `POST /api/v1/auth/patient/claim`.
- Require an authenticated patient account and its password for `POST /api/v1/auth/patient/google/link`. Verify the Google ID token with the official client library and bind only its stable subject. Do not link by matching an email or reuse any historical token hashes.
- Require an exact issuer and audience and an unexpired integer expiry even when the verification library treats a claim as optional. Test the actual signature verifier with local RSA keys and a JWKS fixture.
- For deployment and live verification, follow [Backend staging](backend-staging.md).
