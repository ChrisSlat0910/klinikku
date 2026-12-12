# Klinikku Staff Web

The web workspace covers reception, clinical records and vital signs, referrals, prescriptions and pharmacy inventory, the laboratory, billing, daily reports, staff and roles, clinic settings, and the draft assistant. Reception can check in same-day appointments and assign active visits to consultation rooms. Navigation and actions use the authenticated staff member's effective permissions and the clinic's feature flags. An account lands on a role-aware dashboard with counts, active work, and links to the relevant list and filters.

## Run locally

```sh
npm ci
npm run dev
```

With `NUXT_PUBLIC_API_BASE_URL` unset, open `/preview` for one-click access to all staff roles, platform workspaces and public pages. The preview runs with synthetic data and each workspace keeps its changes in the browser session. The clinic role selector keeps the current clinic demo data while switching roles from the staff workspace.

To use Laravel, set `NUXT_PUBLIC_API_BASE_URL` to the backend origin, for example `http://127.0.0.1:8000`, without an `/api` suffix. Run the backend from the same checkout so the frontend can use the staff permission response and the queue doctor roster. For a separate frontend origin, allow that origin in the API's CORS configuration. Use HTTPS for both origins outside local development.

Set Laravel's `WEB_APP_URL` to the deployed web origin so notification links open `/q/<token>`. Queue tracking, the waiting room display and referral verification use Laravel's public API in connected mode.

With a configured Laravel origin, use `/bantuan` for help requests from clinic staff and patients, and `/platform` for the operator console. Run `php artisan migrate` in `apps/api` before opening those pages. Apply `php artisan db:seed --class=PermissionSeeder` during initial setup so clinic owner accounts can be provisioned. Provision each operator with `php artisan platform:operator operator@example.com --role=cs` from an interactive terminal. Use the operator's work email in place of the example. The CLI accepts `owner`, `admin`, `cs`, `engineering`, `security`, `auditor`, `onboarding`, and `billing`. Provision an owner or security operator separate from the team that requests diagnostic access. There are no default platform accounts.

The connected console includes support, the clinic directory, onboarding, incidents, subscription invoices, operator administration, configuration, and audit views. During onboarding, verify the owner's contact and provide the one-time activation code through the verified channel. The owner uses `/aktivasi-pemilik` to choose a password. The code expires after 24 hours and can be reissued until accepted. Subscription billing records invoices and confirmed payments manually. Run an instance with the API origin unset to try the synthetic previews without signing in.

The access token is held in memory. Reloading the app prompts for sign-in again. The staff queue refreshes every 15 seconds while its tab is visible. Filter the queue to a doctor to open that doctor's waiting-room display. The public display shows queue numbers and refreshes every 10 seconds while visible.

## Verify

```sh
npm run lint
npm run typecheck
npm run build
```

Use the [actor map](../../docs/klinikku-actor-map.md) and the [implementation notes](../../docs/staff-web-implementation.md) for coverage and remaining backend dependencies.
