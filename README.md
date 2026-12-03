# LIVERN web portal

This is a new Laravel web project for the browser dashboard and restricted operations panel in the LIVERN Phase 1 agreement. It is separate from the Nami API test page in `..\Dash board`.

## Run locally

Requirements: PHP 8.3+ and the PHP `pdo_sqlite`, `openssl`, `mbstring`, `fileinfo`, and `curl` extensions. Dependencies are already installed in this working copy. Composer is needed when installing or updating dependencies from a clean checkout.

```powershell
cd D:\Livern.no\livern-web
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
# second terminal: alerts and Nami sync every minute, daily summaries (open pages also update live)
php artisan schedule:work
```

Open `http://127.0.0.1:8000`, create an account, and verify the email. With the default local mailer (`MAIL_MAILER=log`), verification and password-reset links are written to `storage/logs/laravel.log`.

To preview the dashboard without connecting real hardware, create an account and run `php artisan app:demo-events your-email@example.com`. This adds synthetic events only in the local environment.

For a clean checkout, install Composer first, run `composer install`, copy `.env.example` to `.env` only if `.env` does not exist, then generate an application key only if `APP_KEY` is empty. Do not rotate `APP_KEY` after Nami tokens have been stored. Never copy `.env` to another environment or commit it.

## Nami sandbox configuration

Set `NAMI_CLIENT_ID` and `NAMI_CLIENT_SECRET` in the local `.env` only. The integration uses those credentials server-side, requests a service token, and encrypts the stored Place access and refresh tokens with `APP_KEY`. Linking a Place is only available to that household's administrator.

The Nami webhook endpoint is `POST /api/nami/webhook`. Configure `NAMI_WEBHOOK_PUBLIC_KEY_PATH` with the Nami-provided ES256 public key file before registering the endpoint. It rejects requests when signature verification is not configured. Confirm Nami's exact signed-event claim format and key-rotation process against the partner documentation before registering it for live data.

Use synthetic or anonymised data for development. Do not connect real household data until the required GDPR Article 28 agreement, transfer safeguards and approved processing locations/subprocessors are in place.

## Restricted operations access

Create and verify the account first, then grant operations access explicitly:

```powershell
php artisan app:make-staff admin@example.com
```

There is no public registration path for staff privileges.

## Assigning Nami Places to customers

Nami has no API that lists a client's places, so staff keep the list in LIVERN:

1. The customer registers a LIVERN account.
2. Staff open **Operations → Nami Places**, enter the Place ID and a name, and assign it to the customer's email.
3. On their household page the customer picks the place from a dropdown and clicks **Link this place**. Zones, rooms and devices then load from Nami automatically.

Users can only link places assigned to them, and a place can be linked to one household only. Staff can still link any Place ID directly.

## Mobile app API, alerts and deployment

- **Mobile API** (`/api/v1`, Sanctum bearer tokens): see [docs/MOBILE_API.md](docs/MOBILE_API.md) and the Postman collection `docs/livern_mobile_api.postman_collection.json`.
- **Alerts**: `php artisan app:evaluate-alerts` (scheduled every minute) checks morning inactivity, night-time door opening, prolonged inactivity, device offline/reconnect, low battery and the daily summary. Alerts are stored once per occurrence and sent to every household member by email and/or push (FCM), as set in the household's alert settings.
- **Push**: set `FCM_CREDENTIALS_PATH` to the Firebase service-account JSON. Without it, push is skipped and logged; alerts still appear in the web and app.
- **Nami sync**: automatic and live. Open pages check every 10 s and refresh from Nami when data is over 30 s old (sections update in place). It also runs on sign-in (web or app), right after a place is linked, and every minute in the background (`NAMI_SYNC_EVERY_MINUTES`). Past history fills in by itself up to `NAMI_HISTORY_DAYS` (default 30). The Nami webhook adds changes instantly once registered. Manual: `php artisan app:nami-sync`; `--days=N` backfills up to 90 days.
- **Deployment, backups, restore**: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) and the files in `deploy/`.

## Current implementation boundaries

- Alert thresholds use the defaults in `App\Models\AlertRule::DEFAULTS` until LIVERN confirms the final rules and recipients.
- The webhook expects an ES256 compact JWT and maps `motion_state` / `device_state` (door `open`) onto normalised event types (`HouseholdEvent::normaliseType`). Confirm the exact Nami payload schema and key lifecycle before live registration.
- Email delivery needs a real mail provider in production (`MAIL_MAILER=log` locally).
- The Flutter apps are a separate project that uses the API above.

Do not treat this build as production-ready until live Nami acceptance tests, alert delivery tests, security/privacy review, backup/restore test and deployment checks are complete.
