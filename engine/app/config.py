from functools import lru_cache

from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_file=".env", env_prefix="SAVECLIPP_", extra="ignore")

    api_secret: str
    host: str = "0.0.0.0"
    port: int = 8090
    storage_path: str = "/var/lib/saveclipp/jobs"
    max_file_size_bytes: int = 524_288_000
    max_duration_seconds: int = 14400
    download_timeout_seconds: int = 10800
    max_concurrent_downloads: int = 2
    file_ttl_seconds: int = 3600
    rate_limit_per_minute: int = 30
    allowed_domains: str = "youtube.com,youtu.be,tiktok.com,instagram.com,facebook.com,vimeo.com,dailymotion.com,reddit.com,x.com,twitter.com,pinterest.com"
    blocked_domains: str = ""
    blocked_keywords: str = ""

    @property
    def domains(self) -> set[str]:
        return {item.strip().lower().removeprefix("www.") for item in self.allowed_domains.split(",") if item.strip()}


@lru_cache(maxsize=1)
def get_settings() -> Settings:
    return Settings()
