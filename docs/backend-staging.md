# Backend staging

Use an isolated staging host, database, Redis instance, and synthetic patient records. Keep OAuth and provider configuration in the deployment secret store.

## Deploy

1. Deploy the selected `develop` commit with PHP 8.5 and the locked Composer dependencies. Serve Laravel over HTTPS with `APP_ENV=staging` and `APP_DEBUG=false`.
2. Configure the staging database, Redis, `APP_URL`, `APP_KEY`, and `QUEUE_CONNECTION=redis`. Verify the configured cache, session, and broadcast drivers match the target services.
3. Run `php artisan migrate --force`. Seed only demo permissions and synthetic fixtures when needed.
4. Start managed processes for `php artisan queue:work redis --timeout=30` and `php artisan schedule:work`. If using Reverb, start `php artisan reverb:start` and configure its TLS proxy.
5. Set `GOOGLE_CLIENT_ID` to the staging OAuth client ID and use the staging application's allowed origin. Set `FONNTE_TOKEN` to a sandbox or test recipient credential. Leave integrations disabled until their settings are available.

## Verify

- Confirm `/api/health` returns HTTP 200 with healthy MySQL and Redis. In an isolated instance, verify that a dependency failure produces HTTP 503.
- Walk a synthetic visit from reception registration to RME, prescription, dispensing, and receipt. Verify the staff views use separate accounts.
- Verify that the queue worker processes a test notification and that the recovery command requeues an aged pending notification. Confirm the scheduler lists `notifications:recover-pending`.
- With a staging OAuth client and a test Google account, link it while signed in to the patient account. Verify that Google login works for the linked clinic and rejects an unrelated test account or wrong clinic.
- With a synthetic legacy profile, have staff verify ownership and issue a claim. Verify expiry, successful redemption, and rejection of reuse. Audit the staff identifier and consumption timestamp without logging the claim code.

GitHub Actions exercises isolated MySQL, Redis, and a local provider fixture. The staging host and live OAuth and messaging checks must be verified separately.
