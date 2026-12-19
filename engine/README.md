# SaveClipp Engine

SaveClipp Engine is a small self-hosted FastAPI process for authorized public video downloads. Laravel and MySQL remain the source of truth for users, subscriptions, restrictions, history, queue state and the public UI. The engine only analyzes/processes media and is reachable through `X-Engine-Secret`.

## Local development

```bash
cd engine
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements.txt
cp .env.example .env
uvicorn app.main:app --host 127.0.0.1 --port 8090
```

FFmpeg must be installed and available on `PATH`. The service does not bypass DRM, authentication, paywalls or private content. `yt-dlp` is a replaceable extraction adapter, not the Laravel application boundary. Keep the engine storage path on a private local filesystem.

## API

Every endpoint requires `X-Engine-Secret`. The Laravel server calls these routes; do not expose the secret in browser JavaScript.

- `GET /api/v1/health`
- `PUT /api/v1/config` for Laravel-synchronized runtime limits
- `GET /api/v1/platforms`
- `POST /api/v1/analyze` with `{ "url": "https://..." }`
- `POST /api/v1/formats` with `{ "url": "https://..." }`
- `POST /api/v1/downloads` with `{ "job_id": "123", "url": "https://...", "format": "mp4", "format_id": "137" }`; returns newline-delimited progress events
- `POST /api/v1/downloads/{job_id}/cancel`
- `GET /api/v1/downloads/{job_id}/file`

Laravel owns the durable job record and dispatches `ProcessDownloadJob` to the MySQL-backed database queue. The engine does not maintain a second queue or process-local job registry. Local files are stored under the engine storage path using the Laravel job ID, and Laravel exposes only temporary signed download routes.

## Production

Run the engine as one localhost systemd process using `saveclipp-engine.service`, and run Laravel's database queue worker plus scheduler. Docker Compose is optional. Configure Laravel's Download Engine settings with the private engine URL and the same secret. Do not add Redis or another queue service.

Live extraction must be tested with authorized, public URLs after deployment. Platform support is only enabled when the configured `yt-dlp` version can extract that platform in the deployment environment.
