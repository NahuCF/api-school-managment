# Deployment

Target: the existing VPS `31.97.171.237` (Ubuntu 24.04 — same host as agendaria/wizzova: PHP 8.4-FPM, Postgres 16, Redis, Nginx, Supervisor already installed).

**No public domain yet.** The vhosts serve by IP: API on port **8080**, app on port **8081** (`server_name _`). When a domain is chosen: set `server_name`, run certbot, switch to 80/443, and update `NUXT_PUBLIC_API_BASE_URL` + CORS.

| Port | Service | Document root |
|------|---------|---------------|
| 8080 | Laravel API (PHP 8.4-FPM) | `/var/www/school-api/current/public` |
| 8081 | Nuxt SPA static build | `/var/www/school-app/current/public_dist` |

Blue/green layout per project, identical to agendaria (`blue/`, `green/`, `shared/{.env,storage}`, `current` symlink).

## First-time setup (once, as root)

```bash
# 1. Postgres role + db
sudo -u postgres psql -c "CREATE ROLE school LOGIN PASSWORD '<pw>';" \
                     -c "CREATE DATABASE school OWNER school;"

# 2. Directories
mkdir -p /var/www/school-api/shared/storage /var/www/school-app/shared
cp .env.production.example /var/www/school-api/shared/.env   # then fill in + php artisan key:generate --show

# 3. Nginx + supervisor + firewall
cp deploy/nginx-school-api.conf /etc/nginx/sites-available/school-api
ln -s /etc/nginx/sites-available/school-api /etc/nginx/sites-enabled/
# (same for the app repo's deploy/nginx-school-app.conf)
cp deploy/supervisor-school-api-horizon.conf /etc/supervisor/conf.d/school-api-horizon.conf
supervisorctl reread && supervisorctl update
ufw allow 8080 && ufw allow 8081
nginx -t && systemctl reload nginx

# 4. Deploy scripts
cp deploy/school-api-deploy.sh /home/deploy/scripts/
# (app repo: deploy/school-app-deploy.sh)
chmod +x /home/deploy/scripts/school-*.sh

# 5. First deploy
bash /home/deploy/scripts/school-api-deploy.sh
bash /home/deploy/scripts/school-app-deploy.sh
```

## CI deploys

`.github/workflows/deploy.prod.yml` on each repo: push to `main` → SSH deploy.
Inactive until you set repo variable `DEPLOY_ENABLED=true` and secrets
`PROD_SERVER_HOST` / `PROD_SERVER_USER` / `PROD_SSH_PRIVATE_KEY`.

## Scheduler

Add to root crontab (the reminder dispatch + charge generation depend on it):

```
* * * * * cd /var/www/school-api/current && php artisan schedule:run >> /dev/null 2>&1
```

## Rollback

```bash
ln -sfn /var/www/school-api/<old-color> /var/www/school-api/current
systemctl reload php8.4-fpm && nginx -s reload
supervisorctl start school-api-<old-color>-horizon && supervisorctl stop school-api-<new-color>-horizon
```
