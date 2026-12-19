# Local startup

The application uses Laravel, Tailwind CSS, MySQL, the database queue, one private FastAPI process, yt-dlp, FFmpeg and local storage. Redis and Docker are not required.

## macOS

```bash
brew install php mysql python ffmpeg
python3 -m venv engine/.venv
engine/.venv/bin/pip install -r engine/requirements.txt
cp engine/.env.example engine/.env
```

Set a local secret in `engine/.env`:

```dotenv
SAVECLIPP_API_SECRET=replace-with-a-long-random-local-secret
SAVECLIPP_STORAGE_PATH=../storage/app/private/saveclipp
```

Create/configure the MySQL database, then run:

```bash
php artisan migrate --no-interaction
bash scripts/start-local.sh
```

The website is available at `http://127.0.0.1:8000`.

## Ubuntu

Install `php-cli` with the Laravel PHP extensions, `mysql-server`, `python3-venv` and `ffmpeg`, then use the same virtual environment and `.env` steps. Use the provided systemd unit for the engine, plus systemd or Supervisor for the Laravel database queue worker and scheduler. Docker remains optional.

## Queue and cleanup

Keep `QUEUE_CONNECTION=database`. The existing Laravel `jobs` migration supplies the queue table. Run `php artisan queue:work database --queue=media-tools,downloads` and `php artisan schedule:work` during development or configure them as services. The scheduled `downloads:cleanup` and `advanced-media:cleanup` commands expire database records and remove expired local artifacts.
