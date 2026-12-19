import os
import shutil
import threading
from typing import Any, Callable

from ..errors import EngineError
from .adapters import ExtractorAdapter
from .media_processing import MediaProcessingService
from .storage import TemporaryStorageManager


class DownloadProcessor:
    """Execute one Laravel-owned download without keeping job state in Python."""

    def __init__(self, storage_path: str, adapter: ExtractorAdapter, concurrency: int, timeout: int, max_file_size: int, ttl: int):
        self.storage = TemporaryStorageManager(storage_path, ttl)
        self.adapter = adapter
        self.media = MediaProcessingService()
        self.timeout = timeout
        self.max_file_size = max_file_size
        self._active = 0
        self._lock = threading.Lock()
        self.concurrency = max(1, concurrency)
        self._semaphore = threading.BoundedSemaphore(self.concurrency)

    def process(self, job_id: str, url: str, format_id: str, output_format: str, progress: Callable[[dict[str, Any]], None], audio_bitrate: int | None = None, audio_sample_rate: int | None = None, audio_channels: int | None = None, audio_normalize: bool = False, source_has_audio: bool = False, subtitle_timestamps: bool = True, subtitle_line_breaks: str = "preserve") -> tuple[str, int, dict[str, Any]]:
        if not self._semaphore.acquire(timeout=self.timeout):
            raise EngineError("The download engine is busy. Please try again.", "engine_busy", 429)

        with self._lock:
            self._active += 1

        try:
            self.media.validate_format(output_format)
            directory = self.storage.job_directory(job_id)
            if shutil.disk_usage(directory).free < 100 * 1024 * 1024:
                raise EngineError("Temporary storage is too low to process this file safely.", "storage_unavailable", 503)
            filename = self.adapter.download(url, format_id, output_format, directory, lambda data: self._progress(job_id, data, progress), audio_bitrate, source_has_audio, subtitle_timestamps, subtitle_line_breaks)
            if not os.path.isfile(filename):
                raise EngineError("The download did not produce a file.", "file_missing", 502)
            filename = self.media.apply_audio_settings(filename, output_format, audio_bitrate, audio_sample_rate, audio_channels, audio_normalize, lambda data: self._progress(job_id, data, progress))
            media = self.media.validate_file(filename, output_format, audio_bitrate if output_format == "mp3" else None)
            final_path = os.path.join(directory, f"final.{output_format}")
            os.replace(filename, final_path)
            size = os.path.getsize(final_path)
            if size > self.max_file_size:
                self.storage.remove_job(job_id)
                raise EngineError("The downloaded file exceeds the configured size limit.", "file_size_limit")
            return final_path, size, media
        finally:
            with self._lock:
                self._active -= 1
            self._semaphore.release()

    def cancel(self, job_id: str) -> None:
        self.storage.request_cancel(job_id)

    def file(self, job_id: str) -> str:
        return self.storage.completed_file(job_id)

    def cleanup(self) -> int:
        return self.storage.cleanup()

    def stats(self) -> dict[str, int]:
        with self._lock:
            active = self._active
        return {"active_downloads": active, "queued_downloads": 0, "failed_downloads": 0}

    def configure(self, concurrency: int, timeout: int, max_file_size: int, ttl: int) -> None:
        self.timeout = timeout
        self.max_file_size = max_file_size
        self.storage.ttl = ttl
        if concurrency != self.concurrency:
            self.concurrency = max(1, concurrency)
            self._semaphore = threading.BoundedSemaphore(self.concurrency)

    def _progress(self, job_id: str, data: dict[str, Any], callback: Callable[[dict[str, Any]], None]) -> None:
        if self.storage.is_cancelled(job_id):
            raise EngineError("The download was cancelled.", "cancelled", 409)
        callback(data)
