from typing import Any, Literal

from pydantic import BaseModel, Field, HttpUrl


class AnalyzeRequest(BaseModel):
    url: HttpUrl
    playlist_offset: int = Field(default=0, ge=0, le=100000)
    playlist_limit: int = Field(default=20, ge=1, le=20)


class SubtitlePreviewRequest(BaseModel):
    url: HttpUrl
    format_id: str = Field(min_length=1, max_length=200, pattern=r"^[A-Za-z0-9+._-]+__[A-Za-z0-9_-]+__[A-Za-z0-9]+$")


class SubtitlePackageRequest(BaseModel):
    url: HttpUrl
    format_ids: list[str] = Field(min_length=1, max_length=20)
    extension: Literal["srt", "vtt", "txt"] = "srt"
    subtitle_timestamps: bool = True
    subtitle_line_breaks: Literal["preserve", "wrap", "remove"] = "preserve"


class FormatOption(BaseModel):
    value: str
    label: str
    extension: str | None = None
    width: int | None = None
    height: int | None = None
    fps: float | None = None
    bitrate: int | None = None
    filesize: int | None = None
    has_audio: bool = False
    badge: str | None = None
    audio_codec: str | None = None
    video_codec: str | None = None
    sample_rate: int | None = None
    channels: int | None = None


class AnalysisResponse(BaseModel):
    id: str
    title: str | None
    thumbnail: str | None
    webpage_url: str
    platform: str
    duration: int | None
    duration_label: str | None
    audio_available: bool
    video_options: list[FormatOption]
    audio_options: list[FormatOption]
    availability: str | None = None
    age_restricted: bool = False
    is_private: bool = False
    is_live: bool = False
    is_playlist: bool = False
    playlist_count: int = 0
    playlist_id: str | None = None
    playlist_title: str | None = None
    playlist_items: list[dict[str, Any]] = Field(default_factory=list)
    playlist_offset: int = 0
    playlist_has_more: bool = False
    playlist_total_count: int = 0
    subtitle_options: list[dict[str, Any]] = Field(default_factory=list)
    has_drm: bool = False
    categories: list[str] = Field(default_factory=list)
    tags: list[str] = Field(default_factory=list)


class DownloadRequest(BaseModel):
    url: HttpUrl
    format: Literal["mp4", "webm", "mp3", "srt", "vtt", "txt"] = "mp4"
    format_id: str = Field(min_length=1, max_length=80, pattern=r"^[A-Za-z0-9+./_-]+$")
    job_id: str | None = Field(default=None, max_length=64, pattern=r"^[A-Za-z0-9_-]+$")
    audio_bitrate: int | None = Field(default=None, ge=32, le=512)
    audio_sample_rate: int | None = Field(default=None, ge=8000, le=192000)
    audio_channels: int | None = Field(default=None, ge=1, le=2)
    audio_normalize: bool = False
    source_height: int | None = Field(default=None, ge=0, le=10000)
    source_width: int | None = Field(default=None, ge=0, le=10000)
    source_metadata: dict[str, Any] | None = None
    subtitle_timestamps: bool = True
    subtitle_line_breaks: Literal["preserve", "wrap", "remove"] = "preserve"


class JobResponse(BaseModel):
    job_id: str
    status: str
    progress: float = 0
    filename: str | None = None
    filesize: int | None = None
    download_url: str | None = None
    error: str | None = None


class HealthResponse(BaseModel):
    status: str
    version: str
    extractor_version: str | None
    ffmpeg_version: str | None
    active_workers: int
    active_downloads: int
    queued_downloads: int
    failed_downloads: int
    storage_used_bytes: int
    cpu_percent: float | None = None
    memory_used_bytes: int | None = None
    memory_percent: float | None = None
    job_authority: str = "laravel_mysql"
    platforms: list[dict[str, Any]]
