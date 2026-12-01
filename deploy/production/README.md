# CueArena production deployment

This deployment is isolated from both development Compose configurations. It builds tagged images from the sibling `cueas` and `cue_arena` checkouts, uses Caddy for HTTPS/WSS, and publishes only ports 80 and 443. MySQL, PHP-FPM, and Reverb's internal application connection are not host-published. phpMyAdmin and a scheduler are intentionally omitted.

The Compose file lives in `cueas/deploy/production`. Its build contexts expect this layout on the VPS:

```text
/opt/cuearena/
  cueas/
  cue_arena/
```

The exact application commit must include all intended code and migrations. This is especially important for the shared scoring and live-score files currently present as untracked local files. Review the two repositories before creating a release; do not deploy an accidental working-tree snapshot.

## Fresh VPS setup

Use Ubuntu 24.04 LTS, at least 4 vCPU, 8 GB RAM, and 80 GB NVMe for the initial single-node deployment. Configure a provider firewall and host firewall to allow TCP 80/443 and SSH only from a trusted address or VPN. Docker-published ports can bypass common UFW rules, so verify host filtering through Docker's `DOCKER-USER` chain or an equivalent provider firewall policy.

Install Docker Engine from Docker's official Ubuntu apt repository with the Compose plugin. Do not use the convenience install script for production. On a fresh Ubuntu 24.04 VPS, run:

```sh
sudo apt-get update
sudo apt-get install -y ca-certificates curl git openssl
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc
sudo tee /etc/apt/sources.list.d/docker.sources >/dev/null <<'EOF'
Types: deb
URIs: https://download.docker.com/linux/ubuntu
Suites: noble
Components: stable
Architectures: amd64 arm64
Signed-By: /etc/apt/keyrings/docker.asc
EOF
sudo apt-get update
sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
sudo systemctl enable --now docker
sudo docker version
sudo docker compose version
```

These package and repository steps follow Docker's [official Ubuntu installation guide](https://docs.docker.com/engine/install/ubuntu/). Check that guide when pinning a specific Engine package version or changing Ubuntu releases.

Use `docker` for the commands below; prefix them with `sudo` if Docker access has not been granted through an approved mechanism. Docker group membership grants root-equivalent host access. Clone the reviewed backend and frontend release commits into the sibling layout above. Replace the repository and commit placeholders with the reviewed values:

```sh
sudo mkdir -p /opt/cuearena
sudo chown "$(id -un):$(id -gn)" /opt/cuearena
cd /opt/cuearena
BACKEND_REPOSITORY='REPLACE_WITH_BACKEND_GIT_URL'
FRONTEND_REPOSITORY='REPLACE_WITH_FRONTEND_GIT_URL'
BACKEND_COMMIT='REPLACE_WITH_REVIEWED_BACKEND_COMMIT'
FRONTEND_COMMIT='REPLACE_WITH_REVIEWED_FRONTEND_COMMIT'
git clone "$BACKEND_REPOSITORY" cueas
git clone "$FRONTEND_REPOSITORY" cue_arena
git -C cueas checkout "$BACKEND_COMMIT"
git -C cue_arena checkout "$FRONTEND_COMMIT"
git -C cueas rev-parse HEAD
git -C cue_arena rev-parse HEAD
```

Before starting Caddy, configure DNS A/AAAA records for `FRONTEND_DOMAIN`, `API_DOMAIN`, and `WEBSOCKET_DOMAIN` to the VPS. This repository does not change DNS. Caddy requests certificates automatically after those names resolve and ports 80/443 are reachable.

## Configure secrets and domains

From `cueas/deploy/production`:

```sh
cp .env.production.example .env.production
cp .env.backup.example .env.backup
chmod 600 .env.production .env.backup
```

Edit both files. Replace every example domain, credential, mail setting, and the image tag. Use one immutable release identifier for `IMAGE_TAG`, and record the two actual repository commit IDs alongside it. The frontend and backend are separate repositories, so one Git commit SHA cannot identify both source revisions. Set `VITE_*` mock flags to false. Generate a unique Laravel key once with `openssl rand -base64 32`, prefix its value with `base64:`, and store it as `APP_KEY`. Use independent random values for the database root password, application database password, Reverb secret, and Restic repository password. Never regenerate the Laravel key after encrypted data has been stored.

Set `RESTIC_REPOSITORY` to an S3-compatible repository outside the VPS and provide credentials limited to that repository. Restic encrypts backup contents using `RESTIC_PASSWORD`; keep that password in a separate secure location because losing it makes backups unrecoverable. The backup service receives only its own backup credentials plus read access to the database and storage volumes.

For Google sign-in, set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in `.env.production`. Compose passes them into Laravel and derives the frontend URL and Google callback URL from `FRONTEND_DOMAIN` and `API_DOMAIN`. Register `https://backend.cuesboard.com/auth/google/callback` in Google Cloud. Recreate the PHP application services after changing these values so their entrypoints refresh the configuration cache. Empty credentials leave Google sign-in unavailable without disabling other authentication.

The Compose build derives the frontend API origin from `API_DOMAIN`, the public WebSocket hostname from `WEBSOCKET_DOMAIN`, and the browser key from `REVERB_APP_KEY`. `VITE_*` values are public build-time configuration. The backend uses `REVERB_HOST=reverb` and HTTP on the private network for Laravel broadcasts; browsers use the configured WebSocket hostname, port 443, and HTTPS/WSS.

## Build and first deployment

Run commands from `cueas/deploy/production` and keep `.env.production` and `.env.backup` present:

```sh
docker compose --env-file .env.production -f compose.yml config --quiet
docker compose --env-file .env.production -f compose.yml build --pull
docker compose --env-file .env.production -f compose.yml up -d mysql
docker compose --env-file .env.production -f compose.yml ps
```

Initialize the encrypted off-server repository once:

```sh
docker compose --env-file .env.production -f compose.yml run --rm --no-deps --entrypoint restic backup init
```

Take an initial backup before the first migration. It captures the empty database and creates the off-server restore point for the new deployment:

```sh
docker compose --env-file .env.production -f compose.yml run --rm --no-deps --entrypoint /usr/local/bin/backup-once.sh backup
```

Run the database migration only after taking a backup and reviewing the exact release migrations:

```sh
docker compose --env-file .env.production -f compose.yml run --rm migrate
```

The `migrate` service is a one-off `ops` profile service. Application startup never generates `APP_KEY`, runs migrations, or seeds data. Start the services after the migration succeeds:

```sh
docker compose --env-file .env.production -f compose.yml up -d
docker compose --env-file .env.production -f compose.yml ps
docker compose --env-file .env.production -f compose.yml logs --tail=100 proxy frontend backend-nginx php-fpm mysql queue-worker reverb backup
```

Confirm all health checks pass. Verify `/up` on the API domain, direct refresh of `/shared-scoring`, authentication, uploads and payment-proof privacy, and browser WSS connections to the WebSocket domain. Test that score broadcasts are processed by the queue worker and reach a second connected browser. Confirm only ports 80/443 are bound on the public host and that SSH remains restricted.

Named upload volumes start empty. If production needs files from another environment, copy them through a separately reviewed data-transfer procedure after verifying the backup destination and permissions; this deployment never mounts or copies development volumes automatically.

The scheduler is not included because `routes/console.php` currently defines no scheduled application jobs. If a scheduled task is added later, add a separate scheduler service using `php artisan schedule:work` or a host timer and monitor it independently.

## Backups and restore drill

The backup service starts automatically after the main Compose stack starts. It creates a transaction-consistent MySQL dump in a size-limited temporary filesystem, backs up public storage, private payment-proof storage, and `public/uploads` as files, sends them to the encrypted Restic repository, removes the local SQL dump when the run exits, then applies configurable daily/weekly/monthly retention. The defaults are a 1 GiB scratch filesystem, a 1536 MiB container memory limit, a 24-hour interval, and retention of 7 daily, 5 weekly, and 12 monthly snapshots. Increase the scratch size and memory limit together if the compressed database dump may exceed 1 GiB; keep the total service limits within the VPS memory budget.

Check the last backup and logs:

```sh
docker compose --env-file .env.production -f compose.yml ps backup
docker compose --env-file .env.production -f compose.yml logs --tail=100 backup
docker compose --env-file .env.production -f compose.yml exec backup restic snapshots
```

Restore a snapshot into a separate staging volume. This does not import data into MySQL or replace live upload volumes:

```sh
docker compose --env-file .env.production -f compose.yml run --rm restore latest
```

The script prints a unique staging directory under the `restore_staging` volume. Inspect restored files with:

```sh
docker compose --env-file .env.production -f compose.yml run --rm --entrypoint sh restore -c 'find /restore -maxdepth 6 -type f -print'
```

The database dump is restored below `backup-work/current/database.sql.gz`; the backed-up volumes are below `data/`. Perform a restore drill against a separately provisioned staging database and staging file volumes. Only a separately approved recovery procedure should import SQL into production. Keep at least one successful restore drill result with the backup records.

## Updates and rollback

For an update, take and verify a fresh backup using the currently deployed configuration before changing the source checkouts or `IMAGE_TAG`. Check out the reviewed release commits in both repositories, record both commit IDs, set `IMAGE_TAG` to a new immutable release identifier, and build the new tagged images. Review migrations before running the one-off migration service. After the migration succeeds, recreate the application and backup services:

```sh
docker compose --env-file .env.production -f compose.yml run --rm --no-deps --entrypoint /usr/local/bin/backup-once.sh backup
docker compose --env-file .env.production -f compose.yml exec backup restic snapshots
docker compose --env-file .env.production -f compose.yml build --pull frontend php-fpm backend-nginx backup
docker compose --env-file .env.production -f compose.yml run --rm migrate
docker compose --env-file .env.production -f compose.yml up -d --no-deps frontend php-fpm backend-nginx queue-worker reverb backup
docker compose --env-file .env.production -f compose.yml exec php-fpm php artisan queue:restart
```

Check health and logs, then verify API, authentication, file access, WSS, and live score delivery. Keep the previous image tags available. For a code-only rollback, restore the previous `IMAGE_TAG` value and recreate its services:

```sh
docker compose --env-file .env.production -f compose.yml up -d --no-deps frontend php-fpm backend-nginx queue-worker reverb backup
docker compose --env-file .env.production -f compose.yml exec php-fpm php artisan queue:restart
```

If a migration is not backward-compatible, restore database and files into a controlled recovery window from the off-server backup; do not assume rolling the image back also reverses a schema change.

Do not use `docker compose down -v`, volume prune commands, automatic seeders, or the development `composer setup` command on the production host. The `mysql_data`, uploaded-file, Caddy certificate, and backup volumes are persistent production data.

## Operational checks

```sh
docker compose --env-file .env.production -f compose.yml ps
docker compose --env-file .env.production -f compose.yml logs --tail=200
docker compose --env-file .env.production -f compose.yml exec php-fpm php artisan queue:failed
docker compose --env-file .env.production -f compose.yml exec backup restic snapshots
```

Configure provider-level alerts for VPS disk, memory, CPU, TLS expiry/availability, and backup health. Keep Docker daemon access restricted to trusted administrators; membership in the Docker group grants root-equivalent host control.

For Facebook sign-in, set `FACEBOOK_CLIENT_ID` and `FACEBOOK_CLIENT_SECRET` in `.env.production`; Compose derives the callback from `API_DOMAIN`. The frontend needs the completion and verification flow documented in `docs/facebook-authentication.md`, and the queue worker and mail delivery must be operational. Follow that document for Meta settings and account-recovery limitations.
