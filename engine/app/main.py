import asyncio
import hmac
import io
import json
import logging
import mimetypes
import os
import shutil
import time
import uuid
import zipfile
from collections import defaultdict, deque
from typing import AsyncIterator
from urllib.parse import urlparse

from fastapi import Depends, FastAPI, Header, Request
from fastapi.responses import FileResponse, JSONResponse, Response, StreamingResponse

from .config import get_settings
from .errors import EngineError
from .schemas import AnalyzeRequest, AnalysisResponse, DownloadRequest, HealthResponse, SubtitlePackageRequest, SubtitlePreviewRequest
from .security import validate_public_url
from .services.adapters import ExtractorRegistry, YtDlpAdapter
from .services.jobs import DownloadProcessor
from .services.restrictions import ContentRestrictionService

settings = get_settings()
logger = logging.getLogger("saveclipp.engine")
adapter = YtDlpAdapter(settings.domains)
registry = ExtractorRegistry(adapter, settings.domains)
processor = DownloadProcessor(settings.storage_path, adapter, settings.max_concurrent_downloads, settings.download_timeout_seconds, settings.max_file_size_bytes, settings.file_ttl_seconds)
restrictions = ContentRestrictionService(settings)
app = FastAPI(title="SaveClipp Engine", version="1.0.0", docs_url="/api/docs")
_requests: dict[str, deque[float]] = defaultdict(deque)


async def engine_error_handler(_request: Request, exc: EngineError) -> JSONResponse:
    return JSONResponse(status_code=exc.status_code, content={"status": "error", "error": {"code": exc.code, "message": exc.message}})


app.add_exception_handler(EngineError, engine_error_handler)


async def authenticate(request: Request, x_engine_secret: str | None = Header(default=None)) -> None:
    if not x_engine_secret or not hmac.compare_digest(x_engine_secret, settings.api_secret):
        raise EngineError("Invalid engine credentials.", "unauthorized", 401)
    now = time.time()
    bucket = _requests[request.client.host if request.client else "unknown"]
    while bucket and bucket[0] < now - 60:
        bucket.popleft()
    if len(bucket) >= settings.rate_limit_per_minute:
        raise EngineError("Engine request rate limit exceeded.", "rate_limited", 429)
    bucket.append(now)


def validated_request_url(url: str) -> str:
    cleaned = validate_public_url(url)
    registry.get(urlparse(cleaned).hostname or "")
    return cleaned


@app.get("/api/v1/health", response_model=HealthResponse, dependencies=[Depends(authenticate)])
async def health() -> HealthResponse:
    stats = processor.stats()
    cpu_percent, memory_used_bytes, memory_percent = _system_usage()
    return HealthResponse(status="ok", version=app.version, extractor_version=_extractor_version(), ffmpeg_version=_ffmpeg_version(), active_workers=processor.concurrency, storage_used_bytes=processor.storage.size(), cpu_percent=cpu_percent, memory_used_bytes=memory_used_bytes, memory_percent=memory_percent, job_authority="laravel_mysql", platforms=[{"domain": domain, "enabled": True, "extractor": adapter.name} for domain in sorted(settings.domains)], **stats)


@app.put("/api/v1/config", dependencies=[Depends(authenticate)])
async def update_config(payload: dict[str, int]) -> dict[str, str]:
    allowed = {
        "max_file_size_bytes": (1, 10_737_418_240),
        "max_duration_seconds": (1, 86_400),
        "download_timeout_seconds": (30, 86_400),
        "max_concurrent_downloads": (1, 32),
        "file_ttl_seconds": (300, 86_400),
    }
    for key, (minimum, maximum) in allowed.items():
        if key in payload:
            value = payload[key]
            if not isinstance(value, int) or not minimum <= value <= maximum:
                raise EngineError(f"Invalid engine value for {key}.", "invalid_config")
            setattr(settings, key, value)
    processor.configure(settings.max_concurrent_downloads, settings.download_timeout_seconds, settings.max_file_size_bytes, settings.file_ttl_seconds)
    return {"status": "updated"}


@app.get("/api/v1/platforms", dependencies=[Depends(authenticate)])
async def platforms() -> dict[str, list[dict[str, str | bool]]]:
    return {"platforms": [{"domain": domain, "enabled": True, "extractor": adapter.name} for domain in sorted(settings.domains)]}


@app.post("/api/v1/analyze", response_model=AnalysisResponse, dependencies=[Depends(authenticate)])
async def analyze(payload: AnalyzeRequest) -> AnalysisResponse:
    url = validated_request_url(str(payload.url))
    restrictions.assert_allowed(url)
    result = await asyncio.to_thread(adapter.analyze, url, payload.playlist_offset, payload.playlist_limit)
    if result.is_playlist:
        result = _apply_playlist_restrictions(result, allow_empty_page=payload.playlist_offset > 0)
    restrictions.assert_allowed(url, result.model_dump())
    return result


def _apply_playlist_restrictions(result: AnalysisResponse, allow_empty_page: bool = False) -> AnalysisResponse:
    items = []
    for item in result.playlist_items:
        try:
            restrictions.assert_allowed(str(item.get("url") or ""), item)
            items.append(item)
        except EngineError as exception:
            items.append({
                **item,
                "availability_status": "unavailable",
                "error_code": exception.code,
                "error_message": exception.message,
                "video_options": [],
                "audio_options": [],
                "subtitle_options": [],
                "audio_available": False,
            })

    return result.model_copy(update={"playlist_items": items})


@app.post("/api/v1/formats", dependencies=[Depends(authenticate)])
async def formats(payload: AnalyzeRequest) -> dict[str, list[dict]]:
    result = await analyze(payload)
    return {"video_options": [option.model_dump() for option in result.video_options], "audio_options": [option.model_dump() for option in result.audio_options]}


@app.post("/api/v1/subtitles/preview", dependencies=[Depends(authenticate)])
async def subtitle_preview(payload: SubtitlePreviewRequest) -> dict[str, object]:
    url = validated_request_url(str(payload.url))
    restrictions.assert_allowed(url)
    result = await asyncio.to_thread(adapter.preview_subtitle, url, payload.format_id)

    return {"status": "success", "data": result}


@app.post("/api/v1/subtitles/package", dependencies=[Depends(authenticate)])
async def subtitle_package(payload: SubtitlePackageRequest) -> Response:
    url = validated_request_url(str(payload.url))
    restrictions.assert_allowed(url)
    archive = await asyncio.to_thread(_build_subtitle_archive, url, payload.format_ids, payload.extension, payload.subtitle_timestamps, payload.subtitle_line_breaks)

    return Response(
        content=archive,
        media_type="application/zip",
        headers={"Content-Disposition": 'attachment; filename="saveclipp-subtitles.zip"'},
    )


def _build_subtitle_archive(url: str, format_ids: list[str], extension: str, subtitle_timestamps: bool = True, subtitle_line_breaks: str = "preserve") -> bytes:
    archive = io.BytesIO()
    used_names: set[str] = set()
    with zipfile.ZipFile(archive, "w", zipfile.ZIP_DEFLATED) as package:
        for format_id in format_ids:
            result = adapter.preview_subtitle(url, format_id)
            parts = format_id.split("__")
            language = parts[0]
            source_type = parts[1] if len(parts) > 1 else "manual"
            base_name = f"{language}-{source_type}.{extension}"
            name = base_name
            suffix = 2
            while name in used_names:
                name = f"{language}-{source_type}-{suffix}.{extension}"
                suffix += 1
            used_names.add(name)
            content = adapter.convert_subtitle_content(str(result["content"]), str(result["extension"]), extension, subtitle_timestamps, subtitle_line_breaks)
            package.writestr(name, content.encode("utf-8"))

    return archive.getvalue()


@app.post("/api/v1/downloads", dependencies=[Depends(authenticate)])
async def create_download(payload: DownloadRequest) -> StreamingResponse:
    return StreamingResponse(_download_stream(payload), media_type="application/x-ndjson", headers={"Cache-Control": "no-store"})


def _resolve_download_option(analysis: AnalysisResponse, payload: DownloadRequest):
    available = analysis.audio_options if payload.format == "mp3" else analysis.subtitle_options if payload.format in {"srt", "vtt", "txt"} else analysis.video_options
    exact = next((option for option in available if _option_value(option) == payload.format_id), None)
    if exact is not None:
        return exact

    if payload.format == "mp3":
        audio_options = [option for option in available if getattr(option, "has_audio", False)]
        return max(audio_options, key=lambda option: (option.bitrate or 0, option.filesize or 0), default=None)

    if payload.format in {"srt", "vtt", "txt"}:
        return None

    requested_height = payload.source_height or 0
    if requested_height <= 0:
        return None
    candidates = [option for option in available if option.height == requested_height]
    if not candidates:
        return None
    requested_width = payload.source_width or 0
    return min(
        candidates,
        key=lambda option: (
            abs((option.width or 0) - requested_width) if requested_width else 0,
            0 if option.has_audio else 1,
            -(option.filesize or 0),
        ),
    )


def _option_value(option: object) -> str:
    if isinstance(option, dict):
        return str(option.get("value") or "")
    return str(getattr(option, "value", ""))


async def _download_stream(payload: DownloadRequest) -> AsyncIterator[str]:
    events: asyncio.Queue[dict] = asyncio.Queue()
    loop = asyncio.get_running_loop()
    job_id = payload.job_id or uuid.uuid4().hex
    started_at = time.monotonic()

    def event_payload(status: str, progress: float = 0, **values: object) -> dict:
        elapsed = max(0.0, time.monotonic() - started_at)

        return {
            "status": status,
            "progress": progress,
            "elapsed_seconds": round(elapsed, 2),
            **values,
        }

    async def worker() -> None:
        try:
            await events.put(event_payload("analyzing", stage="Preparing download"))
            url = validated_request_url(str(payload.url))
            restrictions.assert_allowed(url)
            analysis = _validated_source_metadata(payload.source_metadata, url)
            if analysis is None:
                analysis = await asyncio.to_thread(adapter.analyze, url)
            restrictions.assert_allowed(url, analysis.model_dump())
            selected_option = _resolve_download_option(analysis, payload)
            if selected_option is None:
                analysis = await asyncio.to_thread(adapter.analyze, url, force_refresh=True)
                restrictions.assert_allowed(url, analysis.model_dump())
                selected_option = _resolve_download_option(analysis, payload)
            if selected_option is None:
                raise EngineError("That quality is no longer available. Choose another available quality and try again.", "format_unavailable")
            if analysis.duration and analysis.duration > settings.max_duration_seconds:
                raise EngineError("This video exceeds the configured duration limit.", "duration_limit")

            await events.put(event_payload("downloading", stage="Retrieving media"))

            def progress(data: dict) -> None:
                phase = "processing" if data.get("status") == "finished" else "downloading"
                total = data.get("total_bytes") or data.get("total_bytes_estimate") or 0
                downloaded = data.get("downloaded_bytes") or 0
                raw_percentage = min(100, round(float(downloaded) / float(total) * 100, 2)) if total else 0
                percentage = min(90, raw_percentage * 0.9) if phase == "downloading" else 90 + min(9, raw_percentage * 0.09)
                loop.call_soon_threadsafe(events.put_nowait, {
                    "status": phase,
                    "progress": percentage,
                    "stage": "Finalizing download" if phase == "processing" else "Retrieving media",
                    "elapsed_seconds": round(max(0.0, time.monotonic() - started_at), 2),
                    "downloaded_bytes": downloaded or None,
                    "total_bytes": total or None,
                    "speed_bytes": data.get("speed"),
                    "eta_seconds": data.get("eta"),
                })

            selected_value = _option_value(selected_option)
            selected_has_audio = bool(selected_option.get("has_audio", False)) if isinstance(selected_option, dict) else selected_option.has_audio
            for attempt in range(2):
                try:
                    filename, filesize, media = await asyncio.wait_for(asyncio.to_thread(processor.process, job_id, url, selected_value, payload.format, progress, payload.audio_bitrate, payload.audio_sample_rate, payload.audio_channels, payload.audio_normalize, selected_has_audio, payload.subtitle_timestamps, payload.subtitle_line_breaks), settings.download_timeout_seconds)
                    break
                except EngineError as exception:
                    if attempt != 0 or exception.code not in {"format_unavailable", "stream_expired"}:
                        raise

                    await events.put(event_payload("analyzing", stage="Refreshing available media formats"))
                    analysis = await asyncio.to_thread(adapter.analyze, url, force_refresh=True)
                    restrictions.assert_allowed(url, analysis.model_dump())
                    selected_option = _resolve_download_option(analysis, payload)
                    if selected_option is None:
                        raise EngineError("That quality is no longer available. Choose another available quality and try again.", "format_unavailable")
                    if analysis.duration and analysis.duration > settings.max_duration_seconds:
                        raise EngineError("This video exceeds the configured duration limit.", "duration_limit")
                    selected_value = _option_value(selected_option)
                    selected_has_audio = bool(selected_option.get("has_audio", False)) if isinstance(selected_option, dict) else selected_option.has_audio
            elapsed = max(0.001, time.monotonic() - started_at)
            await events.put(event_payload(
                "completed",
                100,
                stage="Completed",
                filename=os.path.basename(filename),
                filesize=filesize,
                validated=True,
                media=media,
                processing_duration_ms=round(elapsed * 1000),
                average_speed_bytes=round(filesize / elapsed) if filesize else None,
            ))
        except asyncio.TimeoutError:
            processor.cancel(job_id)
            await events.put(event_payload("failed", error="The download timed out."))
        except EngineError as exc:
            processor.storage.remove_job(job_id)
            logger.warning("Download job %s failed with code %s: %s", job_id, exc.code, exc.message)
            await events.put(event_payload("cancelled" if exc.code == "cancelled" else "failed", error=exc.message, code=exc.code))
        except Exception as exc:
            processor.storage.remove_job(job_id)
            logger.exception("Download job %s failed unexpectedly: %s", job_id, exc)
            await events.put(event_payload("failed", error="The download could not be completed."))

    task = asyncio.create_task(worker())
    terminal_status = None
    try:
        while True:
            event = await events.get()
            yield json.dumps(event) + "\n"
            if event["status"] in {"completed", "failed", "cancelled"}:
                terminal_status = event["status"]
                await task
                break
    finally:
        if not task.done() and terminal_status is None:
            processor.cancel(job_id)
            task.cancel()
            await asyncio.gather(task, return_exceptions=True)


def _validated_source_metadata(source_metadata: dict | None, url: str) -> AnalysisResponse | None:
    if not source_metadata:
        return None
    try:
        analysis = AnalysisResponse.model_validate(source_metadata)
    except Exception:
        logger.info("Ignoring invalid source metadata for %s; refreshing analysis.", url)
        return None
    if analysis.webpage_url and urlparse(analysis.webpage_url).hostname != urlparse(url).hostname:
        logger.info("Ignoring source metadata for a different host: %s", url)
        return None
    return analysis


@app.post("/api/v1/downloads/{job_id}/cancel", dependencies=[Depends(authenticate)])
async def cancel_download(job_id: str) -> dict[str, str]:
    processor.cancel(job_id)
    return {"status": "cancelled"}


@app.get("/api/v1/downloads/{job_id}/file", dependencies=[Depends(authenticate)])
async def download_file(job_id: str):
    path = processor.file(job_id)
    return FileResponse(path, filename=os.path.basename(path), media_type=mimetypes.guess_type(path)[0] or "application/octet-stream")


@app.on_event("startup")
async def start_cleanup() -> None:
    async def cleanup_loop() -> None:
        while True:
            await asyncio.sleep(min(settings.file_ttl_seconds, 900))
            processor.cleanup()
    asyncio.create_task(cleanup_loop())


def _extractor_version() -> str | None:
    try:
        import yt_dlp
        return yt_dlp.version.__version__
    except (ImportError, AttributeError):
        return None


def _ffmpeg_version() -> str | None:
    binary = shutil.which("ffmpeg")
    if not binary:
        return None
    import subprocess
    result = subprocess.run([binary, "-version"], capture_output=True, text=True, timeout=3, check=False)
    first_line = result.stdout.splitlines()[0] if result.stdout else ""
    return first_line.removeprefix("ffmpeg version ").split(" ", 1)[0] or None


def _system_usage() -> tuple[float | None, int | None, float | None]:
    try:
        import psutil
        memory = psutil.virtual_memory()
        return psutil.cpu_percent(interval=None), memory.used, memory.percent
    except ImportError:
        return None, None, None
