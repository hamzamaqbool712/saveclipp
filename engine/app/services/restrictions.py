from urllib.parse import urlparse

from ..config import Settings
from ..errors import EngineError


class ContentRestrictionService:
    def __init__(self, settings: Settings):
        self.blocked_domains = self._values(settings.blocked_domains)
        self.blocked_keywords = self._values(settings.blocked_keywords)

    def assert_allowed(self, url: str, metadata: dict | None = None) -> None:
        host = (urlparse(url).hostname or "").lower().removeprefix("www.")
        if any(host == domain or host.endswith(f".{domain}") for domain in self.blocked_domains):
            raise EngineError("This website or video is restricted and cannot be processed.", "restricted_content")
        if not metadata:
            return
        text = " ".join(str(metadata.get(key) or "") for key in ("title", "description", "categories", "tags")).lower()
        if any(keyword in text for keyword in self.blocked_keywords):
            raise EngineError("This website or video is restricted and cannot be processed.", "restricted_content")
        if metadata.get("is_private") or metadata.get("age_restricted") or metadata.get("has_drm"):
            raise EngineError("This website or video is restricted and cannot be processed.", "restricted_content")

    @staticmethod
    def _values(value: str) -> set[str]:
        return {item.strip().lower().removeprefix("www.") for item in value.split(",") if item.strip()}
