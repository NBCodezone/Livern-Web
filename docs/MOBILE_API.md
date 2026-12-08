# LIVERN mobile API (v1)

For the Flutter iOS/Android apps. Base URL: `{APP_URL}/api/v1`. All requests and responses are JSON.
Send `Accept: application/json` on every request.

## Connecting the app during development

| Where the app runs | Start the server with | Base URL in the app |
|---|---|---|
| Android emulator | `php artisan serve --host=0.0.0.0 --port=8000` | `http://10.0.2.2:8000/api/v1` |
| iOS simulator | `php artisan serve --port=8000` | `http://127.0.0.1:8000/api/v1` |
| Real phone on the same Wi-Fi | `php artisan serve --host=0.0.0.0 --port=8000` | `http://<PC LAN IP>:8000/api/v1` (find it with `ipconfig`) |
| Production | — | `https://<live domain>/api/v1` |

- Allow port 8000 in Windows Firewall for real-phone testing.
- Android blocks plain `http://` by default. For debug builds add `android:usesCleartextTraffic="true"` in the debug manifest only. Production must use HTTPS.
- Email links (verification, reset) use `APP_URL` in `.env`. Set it to the address the phone can open, e.g. `http://192.168.1.20:8000`, when testing on a phone.
- Run `php artisan schedule:work` in a second terminal so alerts and daily summaries are generated.
- `php artisan app:demo-events you@example.com` adds a week of synthetic activity for UI work.

## Authentication

Bearer tokens (Laravel Sanctum). Store the token in secure storage (`flutter_secure_storage`), never in plain preferences.
Send it as `Authorization: Bearer <token>`. Tokens expire after 30 days (`SANCTUM_TOKEN_EXPIRATION_MINUTES`); on `401` send the user to sign in.

| Method | Path | Body | Notes |
|---|---|---|---|
| POST | `/auth/register` | `name, email, household_name, password, password_confirmation, device_name` | 201 → `{token, user}`. Sends a verification email. |
| POST | `/auth/login` | `email, password, device_name` | 200 → `{token, user}`; 422 on wrong credentials |
| POST | `/auth/forgot-password` | `email` | Always 200 (does not reveal accounts). The reset link opens the web page. |
| GET | `/auth/me` | — | `{user: {id, name, email, email_verified}}` |
| POST | `/auth/email/resend` | — | Resends the verification email |
| POST | `/auth/logout` | `push_token` (optional) | Revokes this token and removes the push token |

Until `email_verified` is `true`, household endpoints return `403`. Show a "check your email" screen with a resend button and re-check `/auth/me`. The verification link works in any browser without signing in.

## Push notifications (Firebase Cloud Messaging)

1. After sign-in (and in `FirebaseMessaging.onTokenRefresh`) call `POST /push-tokens` with `{token, platform: "android"|"ios"}`.
2. On sign-out call `DELETE /push-tokens` with `{token}` (or pass `push_token` to logout).
3. Push `data` contains `alert_id`, `household_id`, `type`. Open the household's alert screen on tap.

Push is sent only when the household has **push notifications** switched on in alert settings and the server has `FCM_CREDENTIALS_PATH` set.

## Households (email must be verified)

`{id}` routes return `404` if the user is not a member: households are isolated.

| Method | Path | Notes |
|---|---|---|
| GET | `/households` | `data[]: {id, name, time_zone, role, nami_connected, last_sync_at}` |
| POST | `/households` | `{name, time_zone?}` → creator becomes admin |
| GET | `/households/{id}` | `household`, `devices[]`, `members[]`, `today` (summary + `hourly_motion`), `last_activity_at`, `open_alerts[]`, `zones[]` (`is_motion`, `motion_since`, `health`, `alert_mode`, `sensitivity` 1–12, `rooms[]`), `zones_updated_at`, `doors[]` (`open`, `online`, `low_battery`, `where`, `changed_at`) |
| GET | `/households/{id}/timeline` | Query: `range=6h\|24h\|7d` (default 24h). `groups[]` per zone → `lanes[]` (`kind` zone/motion/door/other, `name`, `sub`, `summary`, `alert`, `marks[]` with `kind` motion/open/offline/nodata/health-*, `start`, `end`, `left`/`width` in %), plus axis `ticks[]` |
| POST | `/households/{id}/sync` | Pull-to-refresh. Syncs from Nami now unless the data is under 2 minutes old or a sync is already running → `{synced, new_events, last_sync_at, reason: synced\|fresh\|busy\|failed\|not_linked}`. Any member. Sign-in and opening `/households/{id}` with stale data also start a sync automatically. |
| POST | `/households/{id}/live` | Live polling while a household screen is open (every 10–15 s). Refreshes from Nami when data is over 30 s old → `{version, synced, reason, last_sync_at, progress}`. Reload the household only when `version` changes. `fill=1` loads history faster on the first-time loading screen (`progress.history_complete`). Any member. |
| GET | `/households/{id}/nami/places` | Admin only. `{linked_place_id, can_link_any_place_id, data[]: {place_id, label}}`: the Nami Places LIVERN registered for this account that no other household uses. |
| POST | `/households/{id}/nami` | Admin only. `{place_id}` → links the Place and syncs at once → `{household, sync, progress}`. 422 if the Place is not registered for the account or is linked elsewhere. |
| POST | `/households/{id}/nami/create` | Admin only. `{place_name, zone_name?, room_name?}` (defaults "Home", "Living room"; the household's time zone is used) → creates a new Nami Place, links it, registers it to the user and syncs → 201 `{household, sync, progress}`. 422 if the household already has a Place; 502 if Nami fails. Max 5/min. |
| POST | `/households/{id}/nami/pairing-link` | Admin only. → `{code, url, expires_at, expires_in}`: a Nami Setup App link and code for pairing devices, valid about 5 minutes. 422 without a linked Place; 502 if Nami fails. Max 10/min. |
| GET | `/households/{id}/insights` | Activity & rest (like the Nami app's Graphs). Query: `view=day\|week-activity\|week-rest\|overview` (default day), `date=YYYY-MM-DD` (household-local, default today; future dates become today). **day**: `activity` (`total`, `total_seconds`, `door_openings`, `first_at`, `last_at`), `lanes[]` (`kind` zone/motion/door, `name`, `segments[]` with `kind` motion/still/open, `range`, `duration`, `left`/`width` %), `door_history[]` (each recorded opening that day: `door`, `device_id`, `opened`/`closed` local times, `opened_at`/`closed_at` ISO, `open_now`, `duration`, `duration_seconds`, `recorded_by` webhook/sync), `door_history_since` (when LIVERN started recording doors), `ticks[]`, `now_left`, `previous`/`next` dates, and `rest` (`status` ok/no_wake/no_rest/no_activity/no_data/not_started, `total`, `interruptions`, `bed_time`, `out_of_bed_time`, `in_progress`, `segments[]` awake/rest on an 18:00–12:00 axis). **week-activity**: `days[7]`, `average`, `door_openings`. **week-rest**: `nights[7]` (same shape as `rest`), `average`, `nights_counted`. **overview**: one summary row (`out_of_bed_today`, `today_activity`, `last_night_rest`, `rest_average`). |
| GET | `/households/{id}/events` | Query: `from`, `to` (ISO 8601), `type`, `per_page` (≤200), `page`. Newest first, paginated. |
| GET | `/households/{id}/summary` | Query: `date=YYYY-MM-DD` (household-local, default today) |
| GET | `/households/{id}/activity` | Query: `days` (1–90, default 7). Chart data: `hourly_motion_today[24]`, `daily_motion[{date, motion_count}]` |
| GET | `/households/{id}/alerts` | Query: `open_only=1`, `per_page`, `page`. Newest first. |
| GET | `/households/{id}/alert-rules` | `{configured, rules, email_enabled, push_enabled}` |
| PUT | `/households/{id}/alert-rules` | Admin only. Send only the fields that change. |
| POST | `/households/{id}/invitations` | Admin only. `{email, role: "admin"|"viewer"}` |
| POST | `/invitations/{code}/accept` | The code is in the invitation email. Must be signed in with the invited email. |

### Event types
`motion`, `motion_end`, `door_open`, `door_closed`, and other raw Nami types (e.g. `device_state`).

### Alert types
`morning_inactivity`, `night_door`, `prolonged_inactivity`, `device_offline`, `device_reconnected`, `low_battery`, `daily_summary`.
An alert with `resolved_at = null` is still open (e.g. device still offline).

### Alert rule fields
| Field | Type | Default |
|---|---|---|
| `morning_inactivity_enabled` / `morning_inactivity_time` | bool / `HH:MM` | true / `08:00` |
| `night_door_enabled` | bool | true |
| `night_start` / `night_end` | `HH:MM` | `22:00` / `06:00` |
| `prolonged_inactivity_enabled` / `prolonged_inactivity_minutes` | bool / 15–1440 | true / 120 |
| `offline_alerts`, `low_battery_alerts` | bool | true |
| `daily_summary_enabled` / `daily_summary_time` | bool / `HH:MM` | true / `20:00` |
| `email_enabled`, `push_enabled` | bool (delivery) | false |

## Errors
`401` signed out/expired token · `403` not allowed (viewer, or email not verified) · `404` not found or not your household · `422` validation (`{message, errors: {field: [..]}}`) · `429` too many attempts.
