#!/usr/bin/env bash
# Pull and release the latest code. Run from /var/www/livern as the deploy user.
set -euo pipefail
cd /var/www/livern
php artisan down --retry=30
git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan optimize
# OPcache keeps compiled code in memory; reload PHP-FPM so it picks up the new release.
sudo -n systemctl reload php8.3-fpm || echo "Reload PHP-FPM manually: sudo systemctl reload php8.3-fpm"
php artisan up
echo "Deployed $(git rev-parse --short HEAD)"
