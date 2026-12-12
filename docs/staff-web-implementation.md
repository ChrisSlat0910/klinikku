# Klinikku staff web

The staff workspace follows Laravel's existing route, permission, clinic and feature boundaries. Each module should support the actual workflows exposed by its controller. Owner and administrator access follows the permissions returned for the signed-in account.

- [x] Finish the Front Desk workspace with registration dialogs, feedback after successful actions, a queue board, patient activation codes, and billing actions.
- [x] Add clinical workflows from a visit or patient, including vital signs, record history, prescriptions, referrals and laboratory orders.
- [x] Add pharmacy and laboratory workspaces, and keep payment actions in the Front Desk workspace.
- [x] Add daily reporting, staff management and role management using the existing permissions and owner checks.
- [x] Add role-aware clinic dashboards with live counts, a short worklist, permission-filtered shortcuts, and links to the corresponding queue, stock, lab, appointment, or staff filters.
- [x] Exercise the reception, clinical record, lab, dispensing, payment, and reporting chain through the browser with a synthetic Laravel fixture.

The visual structure combines the denser reference table, compact metrics, a contextual panel and a status board. Motion highlights the result of a completed action. Staff modules use synthetic data in previews and keep clinical data within the authenticated clinic when connected to Laravel.

The clinical web relies on the endpoints in `apps/api/routes/api.php`. Connected support uses authenticated Laravel APIs at `/api/v1/support` and `/api/v1/platform`. The patient app is a separate surface. External AI responses, BPJS SQL export on MySQL, and provider-backed notifications require integration environments for end-to-end verification.

## Clinic operations

- Clinic profile changes use the signed-in clinic's ID and the existing settings permissions. Staff can update contact details and timezone. Platform entitlements and provider credentials stay outside the profile endpoint. A timezone change requires clear queues and bookings for the affected clinic dates.
- Same-day appointment check-in uses the existing appointment-to-queue reference. Repeated requests return the original visit. Check-in retains the booked slot, cancellation is blocked once the visit is linked, and completing the visit completes the appointment.
- Consultation rooms are clinic-specific. A room can be assigned to one open visit for the clinic's current day. Moving or closing a visit releases the room for reuse. Historical visits retain their room information. Room management follows the settings permissions, while placement uses the queue call permission.
- Run the consultation room migration before serving the updated web app. The change adds a room catalog and a nullable room reference to visits, so existing visits remain readable.

## Dashboard entry points

- Front Desk sees active queue states, today's appointments, and completed visits with unpaid billing. A doctor sees their own visits and appointments. Their clinical permissions govern what they can do after opening a visit.
- Pharmacy sees active prescriptions and low stock. The laboratory dashboard separates pending and processing orders.
- Clinic management sees visit counts, completed visits, revenue, doctors, rooms, and active staff when those modules are permitted. Accounts can switch among the dashboard views they have access to. Counts come from the existing APIs and sections display their own errors if a source fails.

## Platform and public pages

- The preview directory opens clinic and platform roles with synthetic data and no credentials. A staff role can be changed within the demo without signing out.
- The platform preview includes owner, administrator, customer service, technical support, onboarding, subscription billing, auditor, and security roles. The reporter preview covers clinic and patient reports, and public replies exclude internal notes.
- A support request links one ticket to a temporary diagnostic scope. The preview demonstrates request, approval, activation, expiry, and revocation with a corresponding audit entry. No real patient access, provider response, payment, or system change is made.
- For a connected installation, queue tracking uses the public token endpoint and handles active, closed, invalid, and unavailable states. Display and referral verification continue to use their public endpoints.
- Staff and patients sign in to the help portal with their existing accounts. Ticket ownership binds the account type, account ID, and clinic to each record. Support operators can reply, save an internal note, escalate, and resolve a ticket. The reporter's API excludes internal notes. A reporter reply moves a waiting ticket back into progress.
- The platform uses distinct operator accounts. Admin, customer service, and engineering handle tickets. An owner or security operator can approve or deny a diagnostic request. The requester activates the approval within one hour and can read diagnostics for 15 minutes. Resolution revokes outstanding access. Diagnostics expose clinic status and WhatsApp delivery counts for notifications created in the previous 24 hours. Operator sign-in, support actions, grant decisions, and successful diagnostic reads are recorded in the audit log. Owner, admin, security, and auditor can view audit entries.
- The clinic directory exposes clinic name, slug, category, time zone, and active state to authorized platform roles. The ticket list resolves a clinic name without exposing clinic contact or provider configuration.
- Onboarding staff record and verify applications. A platform owner or administrator creates the clinic and pending owner account in one transaction. Clinic setup starts with walk-in enabled. The operator gives the owner a 24-hour activation code over a verified channel. The backend stores only the hash, and reissuing or redeeming the code invalidates its previous value.
- Authorized incident operators record severity, investigation, monitoring, and resolution. The incident view records operator-reported incidents. Provider health probes continue to run independently.
- Billing operators and owners can record one invoice per clinic and month, with an amount in whole rupiah. They record an already confirmed payment using a unique external reference. The same reference can be retried on the same invoice. The console has no payment gateway or automatic collection.
- Platform owners can change the role or active state of non-owner accounts. Changes revoke their sessions and outstanding diagnostic requests. Initial operator provisioning uses the CLI. Platform configuration can pause new onboarding while existing applications continue to be processed. Changes to these workflows appear in the operator audit.
