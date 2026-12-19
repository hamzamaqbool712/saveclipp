import shutil
import time
from pathlib import Path

from ..errors import EngineError


class TemporaryStorageManager:
    ALLOWED_EXTENSIONS = {".mp4", ".webm", ".mp3", ".srt", ".vtt", ".txt"}

    def __init__(self, root: str, ttl: int):
        self.root = Path(root).resolve()
        self.ttl = ttl
        self.root.mkdir(parents=True, exist_ok=True)

    def job_directory(self, job_id: str) -> str:
        if not job_id or not job_id.replace("-", "").replace("_", "").isalnum():
            raise EngineError("Invalid job identifier.", "invalid_job_id")
        directory = (self.root / job_id).resolve()
        if self.root not in directory.parents:
            raise EngineError("Invalid job storage path.", "invalid_storage_path")
        directory.mkdir(parents=True, exist_ok=True)
        return str(directory)

    def completed_file(self, job_id: str) -> str:
        directory = Path(self.job_directory(job_id))
        if (directory / ".cancel").exists():
            raise EngineError("The download was cancelled.", "cancelled", 409)
        files = [path for path in directory.iterdir() if path.is_file() and path.suffix.lower() in self.ALLOWED_EXTENSIONS]
        if not files:
            raise EngineError("The download file is not ready.", "file_not_ready", 409)
        final_files = [path for path in files if path.name.startswith("final.")]
        path = max(final_files or files, key=lambda item: item.stat().st_mtime)
        if path.stat().st_mtime + self.ttl <= time.time():
            self.remove_job(job_id)
            raise EngineError("The download file has expired.", "file_expired", 410)
        return str(path)

    def request_cancel(self, job_id: str) -> None:
        directory = Path(self.job_directory(job_id))
        (directory / ".cancel").touch()

    def is_cancelled(self, job_id: str) -> bool:
        return (self.root / job_id / ".cancel").is_file()

    def remove_job(self, job_id: str) -> None:
        directory = (self.root / job_id).resolve()
        if self.root not in directory.parents:
            raise EngineError("Invalid job storage path.", "invalid_storage_path")
        shutil.rmtree(directory, ignore_errors=True)

    def cleanup(self) -> int:
        removed = 0
        cutoff = time.time() - self.ttl
        for directory in self.root.iterdir():
            if not directory.is_dir():
                continue
            newest = max((path.stat().st_mtime for path in directory.rglob("*") if path.is_file()), default=directory.stat().st_mtime)
            if newest <= cutoff:
                shutil.rmtree(directory, ignore_errors=True)
                removed += 1
        return removed

    def size(self) -> int:
        return sum(path.stat().st_size for path in self.root.rglob("*") if path.is_file())
