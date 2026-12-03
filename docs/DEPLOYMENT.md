# LIVERN web/API — deployment runbook

Target: an Ubuntu 24.04 VPS in **LIVERN's own account**, with Nginx, PHP 8.3-FPM (OPcache on), MySQL 8 and Redis.
Pick a data centre in Europe close to Norway (for example Stockholm, Helsinki, Frankfurt or Amsterdam): it keeps
personal data in the EU/EEA and keeps the Nami API and the users close, which is what makes updates fast.
Start with 2 vCPU / 4 GB RAM. Files referenced here are in `deploy/`. See section 8 for real-time data and speed.

## 1. Server setup (once)

```bash
sudo apt update && sudo apt install -y nginx mysql-server unzip git \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-sqlite3 php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-bcmath php8.3-intl \
  php8.3-opcache php8.3-redis redis-server
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
```

Database:
```sql
CREATE DATABASE livern CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'livern'@'localhost' IDENTIFIED BY '<strong password>';
GRANT ALL PRIVILEGES ON livern.* TO 'livern'@'localhost';
```

## 2. First deploy

```bash
sudo mkdir -p /var/www/livern && sudo chown $USER:www-data /var/www/livern
git clone <LIVERN repository> /var/www/livern && cd /var/www/livern
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate   # only on the FIRST deploy, never again
```

Edit `.env` (never commit it):
```
APP_NAME="LIVERN"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<domain>
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=livern
DB_USERNAME=livern
DB_PASSWORD=<password>
SESSION_SECURE_COOKIE=true
CACHE_STORE=redis          # fast cache and the per-household sync locks
SESSION_DRIVER=redis
REDIS_HOST=127.0.0.1
NAMI_SYNC_EVERY_MINUTES=1  # background sync for every linked home
NAMI_HISTORY_DAYS=30       # past history loaded automatically after linking (Nami keeps ~90 days)
MAIL_*      -> see the email setup guide
NAMI_CLIENT_ID / NAMI_CLIENT_SECRET
# Webhook keys are loaded automatically from https://app.nami.surf/auth/keys (no key file needed).
FCM_CREDENTIALS_PATH=/var/www/livern/storage/app/private/firebase.json
```

```bash
php artisan migrate --force
sudo chown -R www-data:www-data storage bootstrap/cache
chmod 600 .env storage/app/private/*.json storage/app/private/*.pem 2>/dev/null
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Nginx and HTTPS:
```bash
sudo cp deploy/nginx-livern.conf /etc/nginx/sites-available/livern   # edit server_name
sudo ln -s /etc/nginx/sites-available/livern /etc/nginx/sites-enabled/ && sudo nginx -t && sudo systemctl reload nginx
sudo apt install -y certbot python3-certbot-nginx && sudo certbot --nginx -d <domain>
```

Scheduler (alerts every minute, Nami sync every minute via NAMI_SYNC_EVERY_MINUTES, daily summaries, token cleanup). Open pages also refresh live (see section 8):
```bash
sudo crontab -u www-data deploy/crontab.txt
```

Create the first operations account (after registering it on the site):
```bash
php artisan app:make-staff ops@livern.no
```

Create the super admin (Nami console). This prints a one-time password if the account is new:
```bash
php artisan app:make-super-admin superadmin@livern.no
php artisan app:make-super-admin someone@livern.no --revoke   # remove access later
```

## 3. Nami
- **Push API (webhook)**: send Nami support a request to deliver push events for the LIVERN client to `https://<domain>/api/nami/webhook`, for the event types `device_state`, `motion_state`, `device_motion_state`, `place_topology`, `rest_insight_alg_v2` and `rest_insight`. Nothing else to install: LIVERN verifies each event with Nami's published keys (`https://app.nami.surf/auth/keys`, chosen by `kid`) and checks `iss`, `aud` (= `NAMI_CLIENT_ID`), `exp` and `place_id`. Spec copy: `docs/nami/push-api-v1.md`.
- After registration, check Operations or the `nami_push_receipts` table: every delivery is stored there (kept 30 days) with its outcome. Door open/close history only exists from this moment on: Nami has no door history API.
- Link the Place from the household page. The first sync runs at once; past history (NAMI_HISTORY_DAYS) then fills in by itself, 3 days per sync, within a few minutes. `php artisan app:nami-sync --days=N` is still available for a manual backfill.

### Super admin Nami console (hosted test dashboard)
- URL: `https://<domain>/super-admin/nami`. Super admins land here after signing in; everyone else gets 404.
- It replaces `proxy.php`: browser calls go to `/super-admin/nami/proxy`, which requires a signed-in super admin, a CSRF token, HTTPS and a host in `NAMI_CONSOLE_ALLOWED_HOSTS`. It is limited to 120 calls a minute, and each call is logged (user, method, host, path; no bodies or tokens) in `storage/logs`.
- The client_secret is added on the server for the service-token call, so it is never sent to the browser. Tokens live in the tab's sessionStorage only.
- Nginx needs no extra rules: the console is a normal Laravel route. Do **not** upload `Dash board/proxy.php` or `nami-dashboard.html` to the server.
- Switch the console off at any time with `NAMI_CONSOLE_ENABLED=false`, then `php artisan config:cache`.
- After changing the original test dashboard, rebuild the hosted copy on your PC and deploy it:
  `php tools/build-nami-console.php "../Dash board/nami-dashboard.html"`

## 4. Updates
```bash
cd /var/www/livern && bash deploy/deploy.sh
```

## 5. Backups and restore
`deploy/backup.sh` dumps the database and `storage/app`, keeps 14 days, and is run nightly by the crontab.
Copy `/var/backups/livern` off the server too (e.g. Hostinger snapshots or an object-storage bucket owned by LIVERN).

Restore:
```bash
gunzip -c /var/backups/livern/db-YYYYMMDD-HHMM.sql.gz | mysql -u livern -p livern
tar -xzf /var/backups/livern/storage-YYYYMMDD-HHMM.tar.gz -C /var/www/livern
php artisan config:cache
```
Test a restore on a separate database at least once before go-live.

## 6. Health checks
| Check | Command / URL |
|---|---|
| App up | `https://<domain>/up` returns 200 |
| Scheduler running | `php artisan schedule:list`; `household_alerts` gets daily summaries |
| Errors | `storage/logs/laravel.log` |
| Nami sync | Operations panel → last sync per household |

## 7. Security notes
- `APP_KEY` encrypts stored Nami tokens and push tokens: back it up in LIVERN's password manager and **never rotate it** without re-linking Places.
- Secrets live only in `.env` and `storage/app/private`; never in git, logs or the apps.
- Use individual SSH accounts with keys and MFA on the hosting panel.

## 8. Real-time data and speed

How fresh the data is, from fastest to slowest:

| Path | Delay | What to do |
|---|---|---|
| **Nami webhook (Push API)** | seconds | Register `https://<domain>/api/nami/webhook` with Nami support (section 3). Door and online changes are stored the moment they happen, zone status updates at once, and the motion interval follows within seconds. This is the most important step for real time, and the only source of door history. |
| **Live pages** | ~10–40 s | Open household pages check every 10 s and refresh from Nami when the data is over 30 s old. Changed sections update in place (no reload). Nothing to configure. |
| **Background sync** | 1 min | Cron runs the scheduler every minute; every linked home is synced (`NAMI_SYNC_EVERY_MINUTES=1`). |
| Mobile app | on open / pull-to-refresh | `POST /api/v1/households/{id}/sync`, plus automatic sync on sign-in and when a household is opened. |

Each sync sends its Nami calls in parallel and reuses topology and sensitivity for 10 minutes. Measured from a PC in Asia: about 4 s per sync, limited by Nami's device-motion endpoint. Expect clearly less from a European server. Only one sync per home runs at a time (Redis lock).

Server settings that matter for speed:
- **OPcache**: in `/etc/php/8.3/fpm/conf.d/10-opcache.ini` set `opcache.enable=1`, `opcache.memory_consumption=192`, `opcache.max_accelerated_files=20000`, `opcache.validate_timestamps=0` (run `sudo systemctl reload php8.3-fpm` after each deploy; `deploy/deploy.sh` does this).
- **PHP-FPM workers**: in `/etc/php/8.3/fpm/pool.d/www.conf` use `pm = dynamic`, `pm.max_children = 20`, `pm.start_servers = 4`, `pm.min_spare_servers = 2`, `pm.max_spare_servers = 6` for 4 GB RAM. Live checks that trigger a sync hold a worker for a few seconds, so do not go below ~10.
- **Caches**: `php artisan optimize` after every deploy (config, routes, views).
- **Redis** for cache, locks and sessions (set above). The database cache works, but Redis is faster under many open pages.
- **HTTPS with HTTP/2** (certbot + Nginx default config) and gzip for HTML/JSON in Nginx.
- Never use `php artisan serve` in production. It handles one request at a time; on Windows during development, prefer a Laragon virtual host (for example `http://livern-web.test`) so live checks and page loads run in parallel.

Checks after going live:
- `https://<domain>/up` returns 200 (add it to an uptime monitor).
- Operations panel → last sync per household is under a minute old.
- `storage/logs/laravel.log` shows no repeating `Automatic Nami sync failed` warnings.
