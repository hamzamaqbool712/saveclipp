from typing import Any


class ProgressTrackingService:
    @staticmethod
    def update(job: Any, data: dict[str, Any]) -> None:
        if data.get("status") == "downloading" and data.get("total_bytes"):
            job.progress = min(99, float(data.get("downloaded_bytes", 0)) / float(data["total_bytes"]) * 100)
