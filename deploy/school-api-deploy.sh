#!/usr/bin/env bash
# Blue/green deploy for school-api — mirrors agendaria-deploy.sh layout.
# Layout: /var/www/school-api/{blue,green,shared} + current symlink.
set -euo pipefail

PROJECT_DIR=/var/www/school-api
REPO_URL=git@github.com:NahuAloware/api-school-managment.git
PHP_FPM_SERVICE=php8.4-fpm

CURRENT_TARGET=$(readlink -f "$PROJECT_DIR/current" || true)
if [[ "$CURRENT_TARGET" == *blue* ]]; then
  NEW_COLOR=green
  OLD_COLOR=blue
else
  NEW_COLOR=blue
  OLD_COLOR=green
fi

NEW_DIR="$PROJECT_DIR/$NEW_COLOR"
echo "Deploying to $NEW_COLOR (current: $OLD_COLOR)"

if [[ -d "$NEW_DIR/.git" ]]; then
  git -C "$NEW_DIR" fetch origin main
  git -C "$NEW_DIR" reset --hard origin/main
else
  rm -rf "$NEW_DIR"
  git clone --depth 1 --branch main "$REPO_URL" "$NEW_DIR"
fi

cp "$PROJECT_DIR/shared/.env" "$NEW_DIR/.env"
echo "QUEUE_PREFIX=$NEW_COLOR" >> "$NEW_DIR/.env"
echo "HORIZON_PREFIX=school-$NEW_COLOR" >> "$NEW_DIR/.env"

rm -rf "$NEW_DIR/storage"
ln -sfn "$PROJECT_DIR/shared/storage" "$NEW_DIR/storage"

cd "$NEW_DIR"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force

sudo supervisorctl start "school-api-$NEW_COLOR-horizon" || true

ln -sfn "$NEW_DIR" "$PROJECT_DIR/current"
sudo systemctl reload "$PHP_FPM_SERVICE"
sudo nginx -s reload

echo "Waiting for $OLD_COLOR queues to drain (max 120s)..."
sleep 5
for _ in $(seq 1 23); do
  if ! sudo supervisorctl status "school-api-$OLD_COLOR-horizon" 2>/dev/null | grep -q RUNNING; then
    break
  fi
  sleep 5
done
sudo supervisorctl stop "school-api-$OLD_COLOR-horizon" || true

echo "Deployed $NEW_COLOR."
