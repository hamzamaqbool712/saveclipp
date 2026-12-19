# SaveClipp Engine deployment

## Simple local or systemd installation

Install PHP/Laravel requirements, MySQL, Python 3 with `venv`, yt-dlp and FFmpeg. Copy `engine/.env.example` to `engine/.env`, set a long `SAVECLIPP_API_SECRET`, and use a private local path such as `../storage/app/private/saveclipp` for `SAVECLIPP_STORAGE_PATH`.

```bash
python3 -m venv engine/.venv
engine/.venv/bin/pip install -r engine/requirements.txt
php artisan migrate --no-interaction
bash scripts/start-local.sh
```

For production, run `engine/saveclipp-engine.service`, a Laravel `queue:work database --queue=media-tools,downloads` service, and `php artisan schedule:work` under systemd or Supervisor. Keep `QUEUE_CONNECTION=database` and set the queue worker timeout longer than the configured download timeout.

## Ubuntu VPS with optional Docker

1. Install Docker Engine and the Compose plugin.
2. Copy `engine/` to the server and create `engine/.env` from `.env.example`.
3. Generate a secret with `openssl rand -hex 32` and set `SAVECLIPP_API_SECRET`.
4. Restrict port 8090 to the Laravel host with the VPS firewall. Expose only the TLS reverse proxy publicly.
5. Start the service:

```bash
cd engine
docker compose up -d --build
docker compose logs -f saveclipp-engine
```

Point the Laravel admin Download Engine URL at the private service URL, enter the same secret, save, and use Test connection. The Laravel app must be able to reach the engine; browser clients must not.

## macOS local development

```bash
cd engine
python3 -m venv .venv
source .venv/bin/activate
python -m pip install -r requirements.txt
cp .env.example .env
uvicorn app.main:app --reload --host 127.0.0.1 --port 8090
```

Install FFmpeg with the system package manager and confirm that `ffmpeg -version` works. Set Laravel's engine URL to `http://127.0.0.1:8090` only when Laravel and the engine run on the same machine.

## Operational requirements

- Keep the engine secret outside source control and rotate it by updating both services.
- Keep the jobs volume persistent and monitor its size.
- Keep one engine process on the host; increase Laravel database queue workers only after validating CPU, memory and disk limits.
- Test only public videos that the operator is authorized to download. DRM, private content, paywalls and authentication are intentionally unsupported.
- Do not advertise a platform as supported until an authorized live extraction test succeeds in the deployed environment.
