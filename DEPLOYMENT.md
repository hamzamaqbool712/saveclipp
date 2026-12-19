# SaveClipp production deployment

This release contains the Laravel web application and compiled frontend assets. It does not contain local secrets, `node_modules`, the Python virtual environment, customer files, debug screenshots, or development caches.

## Hostinger compatibility

The Laravel application is compatible with a Hostinger PHP/MySQL plan that provides PHP 8.3 or newer and the normal Laravel extensions. Configure the domain document root to the application's `public` directory whenever the plan allows it. The `public/.htaccess` file is included.

The media engine is a separate runtime. Reliable MP4, MP3, subtitle, playlist and media-tool processing requires Python 3, `yt-dlp`, FFmpeg, FFprobe, writable temporary storage, outbound HTTPS and a long-running Laravel queue worker. Do not assume those capabilities on shared PHP hosting. Deploy `SaveClipp-media-engine.zip` and the queue worker on a VPS or another private worker host, then allow the Laravel host to reach the engine over a private HTTPS endpoint. Hostinger shared hosting can serve Laravel, but it is not the recommended location for the engine or a persistent worker.

Redis is not required. The release uses MySQL for the queue and file-based cache/session storage by default.

## Files delivered

- `SaveClipp-Hostinger.zip`: production Laravel source, compiled `public/build`, production Composer dependencies, migrations, seeders, public `.htaccess`, and empty writable-directory placeholders.
- `database.sql`: schema-only MySQL dump from the current application database. It contains no customer rows or credentials.
- `.env.example`: complete production variable template.
- `.env.hostinger.example`: Hostinger-oriented template using file cache/session and the database queue.
- `SaveClipp-media-engine.zip`: FastAPI engine source, Dockerfile, requirements, service unit and deployment instructions. It excludes `.env`, `.venv` and generated media.

## Hostinger deployment

1. Create the website and MySQL database in hPanel. Keep the database name, username, password and host available; use the host shown by hPanel. `127.0.0.1` is the usual value for a database attached to the same Hostinger account, but the panel value is authoritative.
2. Upload `SaveClipp-Hostinger.zip` outside the public directory and extract it. Set the domain document root to `<project>/public`.
3. Create `<project>/.env` from `.env.hostinger.example` or `.env.example`. Set every `CHANGE_ME` value, the real HTTPS `APP_URL`, MySQL values, SMTP values and a new application key.
4. From the project directory, run:

   ```bash
   composer install --no-dev --prefer-dist --optimize-autoloader
   php artisan key:generate --force
   php artisan migrate --force
   php artisan storage:link
   php artisan optimize
   ```

   Do not run `migrate:fresh`, `db:wipe`, demo seeders or any destructive database command against an existing database.
5. Create or promote the first administrator using the existing administrative command, then sign in and configure plans, limits, currencies, supported sites, restrictions, mail and engine settings from the admin panel.
6. Verify that only `public` is web-accessible. Requesting `.env`, `database.sql`, `storage/app/private`, `vendor` or `app` over HTTP must not return source or files.

## Required environment variables

At minimum, production requires:

```dotenv
APP_ENV=production
APP_KEY=base64:generated-by-artisan
APP_DEBUG=false
APP_URL=https://your-domain.example
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_database
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=your_smtp_user
MAIL_PASSWORD=your_smtp_password
MAIL_FROM_ADDRESS=hello@your-domain.example
STRIPE_ENABLED=false
STRIPE_MODE=test
STRIPE_PUBLISHABLE_KEY=
STRIPE_SECRET_KEY=
STRIPE_WEBHOOK_SECRET=
VIDDOWNLOADER_PAYMENTS_CONFIGURED=false
SAVECLIPP_ENGINE_ENABLED=false
SAVECLIPP_ENGINE_URL=https://private-engine.example
SAVECLIPP_ENGINE_SECRET=
```

Keep `SAVECLIPP_ENGINE_ENABLED=false` until the private engine and queue worker pass a real authorized download test. When enabled, the same long random secret must be configured in Laravel and the engine. Never expose that secret to browser JavaScript.

## Cron and queue processing

Hostinger shared plans should run the scheduler every minute:

```cron
* * * * * cd /home/USER/saveclipp && /usr/bin/php artisan schedule:run >> storage/logs/scheduler.log 2>&1
```

The scheduler runs `downloads:cleanup` and `advanced-media:cleanup` every fifteen minutes. If the plan cannot run a persistent worker, use a supported short cron invocation as a fallback:

```cron
* * * * * cd /home/USER/saveclipp && /usr/bin/php artisan queue:work database --queue=media-tools,downloads --sleep=1 --tries=1 --timeout=300 --stop-when-empty >> storage/logs/queue.log 2>&1
```

For real media processing, prefer a VPS/Supervisor/systemd worker:

```bash
php artisan queue:work database --queue=media-tools,downloads --sleep=1 --tries=3 --timeout=3600 --backoff=10,30,60
```

The queue worker and engine must run under a service account with access to the private storage path. Do not run them as root.

## Media engine deployment

On a VPS with Docker:

```bash
unzip SaveClipp-media-engine.zip -d /opt/saveclipp-engine
cd /opt/saveclipp-engine
cp .env.example .env
openssl rand -hex 32
# Put the generated value in SAVECLIPP_API_SECRET in .env.
docker compose up -d --build
docker compose logs -f saveclipp-engine
```

Set `SAVECLIPP_STORAGE_PATH=/var/lib/saveclipp/jobs`, keep port `8090` private, and put TLS/authenticated network access in front of the service. The engine package installs FFmpeg in its container and pins the tested Python dependencies, including `yt-dlp`.

Without Docker, install Python 3.12, create a virtual environment, install `requirements.txt`, install FFmpeg/FFprobe, copy `.env.example` to `.env`, and run the included `saveclipp-engine.service`. The Laravel queue worker remains a separate process.

The engine intentionally does not bypass DRM, private videos, paywalls, login challenges or content restrictions. A provider is considered production-ready only after an authorized live test succeeds in the deployed environment.

## Permissions and security

Use the narrowest permissions supported by the host:

```bash
chmod 640 .env
chmod -R 775 storage bootstrap/cache
chmod 755 public
```

Keep private output under `storage/app/private`; downloads are delivered through signed Laravel routes. Use HTTPS, `APP_DEBUG=false`, a unique `APP_KEY`, SMTP credentials only on the server, Stripe webhook signature verification, regular MySQL backups and log rotation. Do not make the entire project or private storage world-writable.

## Final acceptance checks

After deployment, verify:

1. Home, authentication, account, pricing/checkout and admin routes load without browser-console errors on desktop and mobile widths.
2. `php artisan about`, `php artisan migrate:status`, `php artisan schedule:run` and the queue worker complete successfully.
3. One authorized MP4 and MP3 download reaches `completed`, has a non-zero file size, and downloads through the signed file route.
4. Subtitle export, one playlist ZIP, cancel/retry, expiration cleanup and a deliberately invalid source show terminal success/failure states instead of indefinite loading.
5. Stripe test checkout/webhook and authentication email flows are tested only after real credentials are configured.
6. Logs contain no secrets, stack traces are not shown to users, and direct requests cannot read `.env`, SQL, application source or private media.

This package audit verifies the application, compiled assets and local authorized MP3/MP4 engine path. It cannot certify a specific Hostinger account, DNS, SMTP, Stripe account, provider availability or plan-level process limits until those values are configured on the target host.
