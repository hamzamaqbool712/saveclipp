from abc import ABC, abstractmethod
from concurrent.futures import ThreadPoolExecutor
import logging
import os
import re
import tempfile
import threading
import time
from pathlib import Path
from typing import Any, Callable
from urllib.parse import parse_qs, urlencode, urlparse

from ..errors import EngineError
from ..schemas import AnalysisResponse, FormatOption


logger = logging.getLogger(__name__)


class ExtractorAdapter(ABC):
    name = "base"

    @abstractmethod
    def analyze(self, url: str, playlist_offset: int = 0, playlist_limit: int = 20, force_refresh: bool = False) -> AnalysisResponse:
        raise NotImplementedError

    @abstractmethod
    def download(self, url: str, format_id: str, output_format: str, output_dir: str, progress: Callable[[dict[str, Any]], None], audio_bitrate: int | None = None, source_has_audio: bool = False, subtitle_timestamps: bool = True, subtitle_line_breaks: str = "preserve") -> str:
        raise NotImplementedError


class YtDlpAdapter(ExtractorAdapter):
    name = "yt-dlp"

    def __init__(self, allowed_domains: set[str]):
        self.allowed_domains = allowed_domains
        self._analysis_cache: dict[tuple[str, int, int], tuple[float, AnalysisResponse]] = {}
        self._analysis_cache_lock = threading.Lock()
        self._subtitle_cache: dict[tuple[str, str, str], tuple[float, str, str]] = {}
        self._subtitle_cache_lock = threading.Lock()

    def _youtube_dl(self):
        try:
            import yt_dlp
        except ImportError as exc:
            raise EngineError("The yt-dlp extractor is not installed.", "extractor_unavailable", 503) from exc
        return yt_dlp

    def analyze(self, url: str, playlist_offset: int = 0, playlist_limit: int = 20, force_refresh: bool = False) -> AnalysisResponse:
        cache_key = (url, max(0, playlist_offset), max(1, min(20, playlist_limit)))
        now = time.monotonic()
        with self._analysis_cache_lock:
            cached = self._analysis_cache.get(cache_key)
        if not force_refresh and cached and cached[0] > now:
            return cached[1].model_copy(deep=True)

        playlist_id = self._playlist_id(url)
        yt_dlp = self._youtube_dl()
        is_playlist = playlist_id is not None
        options = {"quiet": True, "no_warnings": True, "skip_download": True, "noplaylist": not is_playlist, "extract_flat": is_playlist}
        if is_playlist:
            options["playliststart"] = playlist_offset + 1
            options["playlistend"] = playlist_offset + playlist_limit
        payload = None
        extraction_error = None
        for candidate_url in self._playlist_candidate_urls(url, playlist_id):
            try:
                with yt_dlp.YoutubeDL(options) as client:
                    payload = client.extract_info(candidate_url, download=False)
                break
            except Exception as exc:
                extraction_error = exc

        if payload is None:
            error = self._analysis_error(extraction_error or RuntimeError("yt-dlp returned no analysis payload"))
            logger.warning("yt-dlp analysis failed with code %s (%s): %s", error.code, type(extraction_error).__name__ if extraction_error else "UnknownError", str(extraction_error)[:500] if extraction_error else "no payload")
            raise error from extraction_error
        if is_playlist or payload.get("_type") == "playlist" or payload.get("entries"):
            entries = [entry for entry in payload.get("entries") or [] if isinstance(entry, dict)]
            items = self._enrich_playlist_items(self._playlist_items(entries, url, playlist_offset))
            dynamic_mix = bool(playlist_id and playlist_id.upper().startswith("RD"))
            total_count = playlist_offset + len(entries) if dynamic_mix else self._playlist_total_count(payload, playlist_offset, len(items))
            available = next((item for item in items if item.get("availability_status") == "available"), None)
            if not available:
                if items or playlist_offset > 0:
                    result = self._playlist_fallback_result(payload, url, playlist_id)
                else:
                    codes = {str(item.get("error_code")) for item in items if item.get("error_code")}
                    code = next(iter(codes)) if len(codes) == 1 else "invalid_media_url"
                    raise EngineError("This playlist did not contain any playable media items.", code)
            else:
                result = AnalysisResponse.model_validate(available["metadata"])
            result = result.model_copy(update={
                "is_playlist": True,
                "playlist_id": playlist_id,
                "playlist_title": payload.get("title"),
                "playlist_count": total_count,
                "playlist_items": [{key: value for key, value in item.items() if key != "metadata"} for item in items],
                "playlist_offset": playlist_offset,
                "playlist_total_count": total_count,
                "playlist_has_more": (dynamic_mix and len(entries) >= playlist_limit) or playlist_offset + len(entries) < total_count,
            })
            self._cache_analysis(cache_key, result)

            return result.model_copy(deep=True)

        result = self._map_analysis(payload, url)
        self._cache_analysis(cache_key, result)

        return result.model_copy(deep=True)

    def _cache_analysis(self, key: tuple[str, int, int], result: AnalysisResponse) -> None:
        with self._analysis_cache_lock:
            self._analysis_cache[key] = (time.monotonic() + 120, result.model_copy(deep=True))

    def preview_subtitle(self, url: str, format_id: str) -> dict[str, Any]:
        parts = format_id.split("__")
        language = parts[0] if parts else ""
        source_type = parts[1] if len(parts) > 1 else "manual"
        requested_extension = parts[2] if len(parts) > 2 else "srt"
        if not re.fullmatch(r"[A-Za-z0-9_-]+", language) or source_type not in {"manual", "automatic", "translated"} or requested_extension not in {"srt", "vtt", "txt"}:
            raise EngineError("That caption track is invalid.", "format_unavailable", 422)

        cache_key = (url, language, source_type)
        now = time.monotonic()
        with self._subtitle_cache_lock:
            cached = self._subtitle_cache.get(cache_key)
        if cached and cached[0] > now:
            content, source_extension = cached[1], cached[2]
            converted = self.convert_subtitle_content(content, source_extension, requested_extension)

            return {"content": converted, "extension": requested_extension, "language": language, "source_type": source_type, "filesize": len(converted.encode("utf-8"))}

        yt_dlp = self._youtube_dl()
        with tempfile.TemporaryDirectory(prefix="saveclipp-subtitle-preview-") as directory:
            options = {
                "quiet": True,
                "no_warnings": True,
                "noplaylist": True,
                "skip_download": True,
                "writesubtitles": source_type == "manual",
                "writeautomaticsub": source_type in {"automatic", "translated"},
                "subtitleslangs": [language],
                "subtitlesformat": "srt/vtt",
                "outtmpl": f"{directory}/%(id)s.%(ext)s",
                "retries": 2,
                "fragment_retries": 2,
                "socket_timeout": 30,
            }
            try:
                with yt_dlp.YoutubeDL(options) as client:
                    client.download([url])
            except Exception as exc:
                error = self._download_error(exc)
                logger.warning("yt-dlp subtitle preview failed with code %s (%s).", error.code, type(exc).__name__)
                raise error from exc

            candidates = sorted(
                (path for path in Path(directory).iterdir() if path.is_file() and path.suffix.lower() in {".srt", ".vtt"}),
                key=lambda path: path.stat().st_mtime,
                reverse=True,
            )
            if not candidates:
                raise EngineError("No captions are available for the selected language.", "subtitles_unavailable", 422)
            source = candidates[0]
            content = source.read_text(encoding="utf-8", errors="replace")
            source_extension = source.suffix.lower().removeprefix(".")
            with self._subtitle_cache_lock:
                self._subtitle_cache[cache_key] = (time.monotonic() + 300, content, source_extension)
            content = self.convert_subtitle_content(content, source_extension, requested_extension)

            return {
                "content": content,
                "extension": requested_extension,
                "language": language,
                "source_type": source_type,
                "filesize": len(content.encode("utf-8")),
            }

    @classmethod
    def convert_subtitle_content(cls, content: str, source_extension: str, output_extension: str, subtitle_timestamps: bool = True, subtitle_line_breaks: str = "preserve") -> str:
        if output_extension == "txt":
            converted = cls._subtitle_text_with_timestamps(content) if subtitle_timestamps else cls._subtitle_text(content)
            if subtitle_line_breaks == "remove":
                return " ".join(line.strip() for line in converted.splitlines() if line.strip()) + "\n"
            return converted
        if output_extension == "srt" and source_extension == "vtt":
            return cls._vtt_to_srt(content)
        if output_extension == "vtt" and source_extension == "srt":
            return cls._srt_to_vtt(content)

        return content

    @staticmethod
    def _playlist_items(entries: list[dict[str, Any]], source_url: str, offset: int = 0) -> list[dict[str, Any]]:
        host = (urlparse(source_url).hostname or "www.youtube.com")
        items = []
        for index, entry in enumerate(entries, start=offset + 1):
            item_id = str(entry.get("id") or "").strip()
            item_url = str(entry.get("webpage_url") or entry.get("original_url") or entry.get("url") or "").strip()
            if item_url and "://" not in item_url and item_id and "youtube" in host:
                item_url = f"https://www.youtube.com/watch?v={item_id}"
            if not item_url and item_id and "youtube" in host:
                item_url = f"https://www.youtube.com/watch?v={item_id}"
            if not item_url:
                continue
            items.append({"index": index, "id": item_id, "title": str(entry.get("title") or f"Playlist item {index}"), "url": item_url, "thumbnail": entry.get("thumbnail"), "duration": entry.get("duration")})
        return items

    @staticmethod
    def _playlist_total_count(payload: dict[str, Any], offset: int, page_size: int) -> int:
        for key in ("playlist_count", "n_entries"):
            value = payload.get(key)
            if isinstance(value, (int, float)) and value >= 0:
                return int(value)

        return offset + page_size

    @staticmethod
    def _playlist_fallback_result(payload: dict[str, Any], source_url: str, playlist_id: str | None) -> AnalysisResponse:
        return AnalysisResponse(
            id=playlist_id or "playlist",
            title=payload.get("title"),
            thumbnail=payload.get("thumbnail"),
            webpage_url=str(payload.get("webpage_url") or source_url),
            platform="YouTube",
            duration=None,
            duration_label=None,
            audio_available=False,
            video_options=[],
            audio_options=[],
            is_playlist=True,
        )

    @staticmethod
    def _playlist_id(url: str) -> str | None:
        values = parse_qs(urlparse(url).query).get("list") or []
        playlist_id = str(values[0]).strip() if values else ""

        return playlist_id if re.fullmatch(r"[A-Za-z0-9_-]+", playlist_id) else None

    @classmethod
    def _playlist_candidate_urls(cls, url: str, playlist_id: str | None) -> list[str]:
        candidates = [url]
        if not playlist_id or not playlist_id.upper().startswith("RD"):
            return candidates

        parts = urlparse(url)
        query = parse_qs(parts.query)
        video_id = str((query.get("v") or [""])[0]).strip()
        host = (parts.hostname or "").lower()
        path_segments = [segment for segment in parts.path.split("/") if segment]
        if not video_id and host == "youtu.be" and path_segments:
            video_id = path_segments[0]
        if not video_id and len(path_segments) > 1 and path_segments[0].lower() in {"embed", "live", "shorts"}:
            video_id = path_segments[1]
        if not video_id and len(playlist_id) == 13 and re.fullmatch(r"[A-Za-z0-9_-]{11}", playlist_id[2:]):
            video_id = playlist_id[2:]
        if not re.fullmatch(r"[A-Za-z0-9_-]{6,}", video_id):
            return candidates

        seeded_url = "https://www.youtube.com/watch?" + urlencode({"v": video_id, "list": playlist_id})
        if seeded_url not in candidates:
            candidates.append(seeded_url)

        return candidates

    def _enrich_playlist_items(self, items: list[dict[str, Any]]) -> list[dict[str, Any]]:
        if len(items) < 2:
            return [self._enrich_playlist_item(item) for item in items]

        with ThreadPoolExecutor(max_workers=min(12, len(items))) as executor:
            return list(executor.map(self._enrich_playlist_item, items))

    def _enrich_playlist_item(self, item: dict[str, Any]) -> dict[str, Any]:
        try:
            metadata = self._analyze_playlist_item_with_retry(str(item["url"]))

            return {
                **item,
                "title": metadata.title or item["title"],
                "thumbnail": metadata.thumbnail or item.get("thumbnail"),
                "duration": metadata.duration if metadata.duration is not None else item.get("duration"),
                "availability_status": "available",
                "error_code": None,
                "error_message": None,
                "video_options": [option.model_dump() for option in metadata.video_options],
                "audio_options": [option.model_dump() for option in metadata.audio_options],
                "subtitle_options": metadata.subtitle_options,
                "audio_available": metadata.audio_available,
                "is_private": metadata.is_private,
                "age_restricted": metadata.age_restricted,
                "has_drm": metadata.has_drm,
                "categories": metadata.categories,
                "tags": metadata.tags,
                "metadata": metadata.model_dump(),
            }
        except EngineError as exception:
            temporary = exception.code in {"source_network_error", "source_rate_limited", "analysis_timeout", "temporary_server_error"}

            return {
                **item,
                "availability_status": "temporary_error" if temporary else "unavailable",
                "error_code": exception.code,
                "error_message": self._playlist_item_error_message(exception),
                "video_options": [],
                "audio_options": [],
                "subtitle_options": [],
                "audio_available": False,
            }

    def _analyze_playlist_item_with_retry(self, url: str) -> AnalysisResponse:
        for attempt in range(2):
            try:
                return self.analyze(url)
            except EngineError as exception:
                if attempt == 1 or exception.code not in {"source_network_error", "source_rate_limited", "analysis_timeout", "temporary_server_error"}:
                    raise

        raise EngineError("The playlist item could not be analyzed.", "temporary_server_error", 503)

    @staticmethod
    def _playlist_item_error_message(exception: EngineError) -> str:
        return {
            "private_video": "Private or unavailable to this downloader.",
            "restricted_content": "Restricted by the source or active content rules.",
            "source_network_error": "Source timed out or did not respond.",
            "source_rate_limited": "The source is temporarily rate-limited.",
            "analysis_timeout": "Analysis timed out.",
            "unsupported_platform": "Unsupported source.",
            "format_unavailable": "No compatible formats were found.",
        }.get(exception.code, "Temporarily unavailable.")

    def download(self, url: str, format_id: str, output_format: str, output_dir: str, progress: Callable[[dict[str, Any]], None], audio_bitrate: int | None = None, source_has_audio: bool = False, subtitle_timestamps: bool = True, subtitle_line_breaks: str = "preserve") -> str:
        yt_dlp = self._youtube_dl()
        if output_format in {"srt", "vtt", "txt"}:
            return self._download_subtitle(yt_dlp, url, format_id, output_format, output_dir, progress, subtitle_timestamps, subtitle_line_breaks)

        postprocessors = []
        if output_format == "mp3":
            postprocessors = [{"key": "FFmpegExtractAudio", "preferredcodec": "mp3", "preferredquality": str(audio_bitrate or 192)}]
            selected_format = format_id
        else:
            if "+" in format_id or source_has_audio:
                selected_format = format_id
            else:
                audio_selector = "bestaudio[ext=webm]/bestaudio" if output_format == "webm" else "bestaudio[ext=m4a]/bestaudio"
                selected_format = f"{format_id}+{audio_selector}/{format_id}"

        options = {
            "quiet": True,
            "no_warnings": True,
            "noplaylist": True,
            "format": selected_format,
            "outtmpl": f"{output_dir}/%(id)s.%(ext)s",
            "merge_output_format": output_format,
            "postprocessors": postprocessors,
            "progress_hooks": [progress],
            "continuedl": True,
            "retries": 5,
            "fragment_retries": 10,
            "file_access_retries": 5,
            "http_chunk_size": 10 * 1024 * 1024,
            "concurrent_fragment_downloads": 8,
        }
        try:
            with yt_dlp.YoutubeDL(options) as client:
                result = client.extract_info(url, download=True)
                filename = client.prepare_filename(result)
                if output_format == "mp3":
                    filename = f"{filename.rsplit('.', 1)[0]}.mp3"
                elif output_format in {"mp4", "webm"}:
                    filename = f"{filename.rsplit('.', 1)[0]}.{output_format}"
                if not os.path.isfile(filename):
                    candidates = sorted(
                        (path for path in os.scandir(output_dir) if path.is_file() and path.name.endswith(f".{output_format}")),
                        key=lambda path: path.stat().st_mtime,
                        reverse=True,
                    )
                    if candidates:
                        filename = candidates[0].path
                if not os.path.isfile(filename):
                    raise EngineError("The download did not produce the requested output format.", "file_missing", 502)
                return filename
        except Exception as exc:
            error = self._download_error(exc)
            logger.warning("yt-dlp download failed with code %s (%s).", error.code, type(exc).__name__)
            raise error from exc

    def _download_subtitle(self, yt_dlp: Any, url: str, format_id: str, output_format: str, output_dir: str, progress: Callable[[dict[str, Any]], None], subtitle_timestamps: bool = True, subtitle_line_breaks: str = "preserve") -> str:
        parts = format_id.split("__")
        language = parts[0] if parts else "all"
        source_type = parts[1] if len(parts) > 1 else "manual"
        options = {
            "quiet": True,
            "no_warnings": True,
            "noplaylist": True,
            "skip_download": True,
            "writesubtitles": source_type == "manual",
            "writeautomaticsub": source_type in {"automatic", "translated"},
            "subtitleslangs": [language],
            "subtitlesformat": "srt/vtt",
            "outtmpl": f"{output_dir}/%(id)s.%(ext)s",
            "continuedl": True,
            "retries": 2,
            "fragment_retries": 2,
        }
        try:
            with yt_dlp.YoutubeDL(options) as client:
                client.download([url])
            candidates = sorted(
                (path for path in Path(output_dir).iterdir() if path.is_file() and path.suffix.lower() in {".srt", ".vtt"}),
                key=lambda path: path.stat().st_mtime,
                reverse=True,
            )
            if not candidates:
                raise EngineError("No captions were available for this media.", "subtitles_unavailable")
            source = str(candidates[0])
            target = os.path.join(output_dir, f"subtitle.{output_format}")
            with open(source, "r", encoding="utf-8", errors="replace") as handle:
                content = handle.read()
            if output_format == "txt":
                content = self._subtitle_text_with_timestamps(content) if subtitle_timestamps else self._subtitle_text(content)
            elif output_format == "srt" and source.lower().endswith(".vtt"):
                content = self._vtt_to_srt(content)
            elif output_format == "vtt" and source.lower().endswith(".srt"):
                content = self._srt_to_vtt(content)
            if output_format == "txt" and subtitle_line_breaks == "remove":
                content = " ".join(line.strip() for line in content.splitlines() if line.strip()) + "\n"
            with open(target, "w", encoding="utf-8") as handle:
                handle.write(content)
            progress({"status": "finished", "downloaded_bytes": os.path.getsize(target), "total_bytes": os.path.getsize(target)})
            return target
        except EngineError:
            raise
        except Exception as exc:
            error = self._download_error(exc)
            raise error from exc

    @staticmethod
    def _subtitle_text(content: str) -> str:
        lines = []
        for line in content.splitlines():
            stripped = line.strip()
            if not stripped or stripped == "WEBVTT" or stripped.isdigit() or "-->" in stripped:
                continue
            if stripped.startswith("NOTE"):
                continue
            lines.append(stripped.replace("<br>", " ").replace("<br/>", " "))
        return "\n".join(lines).strip() + "\n"

    @staticmethod
    def _subtitle_text_with_timestamps(content: str) -> str:
        lines = []
        for line in content.splitlines():
            stripped = line.strip()
            if not stripped or stripped == "WEBVTT" or stripped.isdigit():
                continue
            if stripped.startswith("NOTE"):
                continue
            lines.append(stripped.replace("<br>", " ").replace("<br/>", " "))

        return "\n".join(lines).strip() + "\n"

    @classmethod
    def _vtt_to_srt(cls, content: str) -> str:
        lines = [line for line in content.splitlines() if line.strip() != "WEBVTT"]
        return cls._normalize_subtitle_timestamps("\n".join(lines).strip() + "\n", ",")

    @classmethod
    def _srt_to_vtt(cls, content: str) -> str:
        return "WEBVTT\n\n" + cls._normalize_subtitle_timestamps(content, ".")

    @staticmethod
    def _normalize_subtitle_timestamps(content: str, separator: str) -> str:
        if separator == ",":
            return re.sub(r"(\d{2}:\d{2}:\d{2})\.(\d{3})", r"\1,\2", content)

        return re.sub(r"(\d{2}:\d{2}:\d{2}),(\d{3})", r"\1.\2", content)

    @staticmethod
    def _analysis_error(exc: Exception) -> EngineError:
        message = str(exc).lower()
        if any(value in message for value in (
            "sign in to confirm you're not a bot",
            "sign in to confirm you’re not a bot",
            "confirm you're not a bot",
            "confirm you’re not a bot",
            "use --cookies-from-browser",
            "use --cookies",
        )):
            return EngineError("The source requires an authorized platform session. This service cannot bypass platform authentication.", "source_authentication_required", 422)
        if any(value in message for value in ("429", "too many requests", "rate limit", "rate-limited")):
            return EngineError("The source is temporarily rate-limited.", "source_rate_limited", 429)
        if any(value in message for value in ("timed out", "timeout", "connection reset", "connection refused", "temporary failure in name resolution")):
            return EngineError("The authorized source did not respond.", "source_network_error", 502)
        if ("mix" in message and "playlist" in message) or "playlist type is unviewable" in message:
            return EngineError("This dynamic mix could not be retrieved as a playlist snapshot.", "dynamic_mix_unsupported")
        if "requested format is not available" in message or "no video formats" in message:
            return EngineError("No compatible download formats were found for this video.", "format_unavailable")
        if "http error 403" in message or "server returned 403" in message or ("fragment" in message and "403" in message):
            return EngineError("The media stream expired while downloading.", "stream_expired")
        if any(value in message for value in (
            "private video",
            "sign in",
            "age-restricted",
            "members-only",
            "this video is unavailable",
            "video is unavailable",
            "video unavailable",
        )):
            return EngineError("This video is unavailable or restricted.", "restricted_content")
        if "unsupported url" in message:
            return EngineError("That source is not enabled yet.", "unsupported_platform")

        return EngineError("We could not analyze that public video.", "analysis_failed")

    @staticmethod
    def _download_error(exc: Exception) -> EngineError:
        message = str(exc).lower()
        if any(value in message for value in (
            "sign in to confirm you're not a bot",
            "sign in to confirm you’re not a bot",
            "confirm you're not a bot",
            "confirm you’re not a bot",
            "use --cookies-from-browser",
            "use --cookies",
        )):
            return EngineError("The source requires an authorized platform session. This service cannot bypass platform authentication.", "source_authentication_required", 422)
        if any(value in message for value in ("429", "too many requests", "rate limit", "rate-limited")):
            return EngineError("The source is temporarily rate-limited. Please retry shortly.", "source_rate_limited", 429)
        if "requested format is not available" in message or "no video formats" in message:
            return EngineError("No compatible download formats were found for this video.", "format_unavailable")
        if any(value in message for value in (
            "private video",
            "sign in",
            "age-restricted",
            "members-only",
            "this video is unavailable",
            "video is unavailable",
            "video unavailable",
        )):
            return EngineError("This video is unavailable or restricted.", "restricted_content")

        return EngineError("The video could not be downloaded.", "download_failed")

    def _map_analysis(self, payload: dict[str, Any], source_url: str) -> AnalysisResponse:
        if payload.get("_type") == "playlist" or payload.get("entries"):
            raise EngineError("This link points to a collection rather than an individual media item.", "invalid_media_url")

        formats = payload.get("formats") or []
        video: dict[tuple[int, int], FormatOption] = {}
        audio: dict[str, FormatOption] = {}
        has_audio_stream = False
        for item in formats:
            if not isinstance(item, dict) or not item.get("format_id"):
                continue
            extension = str(item.get("ext") or "")
            vcodec = self._codec(item, "video")
            acodec = self._codec(item, "audio")
            has_audio = self._has_audio(item, acodec)
            has_audio_stream = has_audio_stream or has_audio
            filesize = item.get("filesize") or item.get("filesize_approx")
            if vcodec != "none" and item.get("height"):
                height = int(item["height"])
                width = int(item["width"]) if isinstance(item.get("width"), (int, float)) else None
                bitrate = item.get("tbr") or item.get("vbr")
                if isinstance(bitrate, (int, float)) and isinstance(item.get("abr"), (int, float)) and acodec != "none":
                    bitrate += item["abr"]
                option = FormatOption(value=str(item["format_id"]), label=f"{height}p", extension=extension, width=width, height=height, fps=float(item["fps"]) if isinstance(item.get("fps"), (int, float)) else None, bitrate=int(round(float(bitrate))) if isinstance(bitrate, (int, float)) else None, filesize=int(filesize) if isinstance(filesize, (int, float)) else None, has_audio=has_audio, badge=self._resolution_badge(height), audio_codec=acodec, video_codec=vcodec, sample_rate=int(item["asr"]) if isinstance(item.get("asr"), (int, float)) else None, channels=int(item["audio_channels"]) if isinstance(item.get("audio_channels"), (int, float)) else None)
                video_key = (height, width or 0)
                current = video.get(video_key)
                if current is None or (option.filesize or 0) > (current.filesize or 0):
                    video[video_key] = option
            if has_audio:
                bitrate = int(round(float(item["abr"]))) if item.get("abr") else None
                key = str(bitrate or item["format_id"])
                audio_option = FormatOption(value=str(item["format_id"]), label=f"{bitrate} kbps" if bitrate else "Audio extraction", extension=extension, bitrate=bitrate, filesize=int(filesize) if isinstance(filesize, (int, float)) else None, has_audio=True, audio_codec=acodec, video_codec=vcodec, sample_rate=int(item["asr"]) if isinstance(item.get("asr"), (int, float)) else None, channels=int(item["audio_channels"]) if isinstance(item.get("audio_channels"), (int, float)) else None)
                current_audio = audio.get(key)
                if current_audio is None or (audio_option.filesize or 0) > (current_audio.filesize or 0):
                    audio[key] = audio_option

        payload_audio_available = payload.get("audio_available")
        explicit_audio_available = payload_audio_available is True or payload_audio_available in (1, "1", "true")
        if not payload.get("id") or (not video and not audio):
            raise EngineError("This link did not resolve to an individual media item with usable formats.", "no_usable_formats")

        return AnalysisResponse(id=str(payload.get("id")), title=payload.get("title"), thumbnail=payload.get("thumbnail"), webpage_url=str(payload.get("webpage_url") or source_url), platform=self._platform_name(payload.get("extractor_key") or payload.get("extractor")), duration=int(payload["duration"]) if isinstance(payload.get("duration"), (int, float)) else None, duration_label=self._duration_label(payload.get("duration")), audio_available=explicit_audio_available or has_audio_stream or bool(audio), video_options=[video[key] for key in sorted(video)], audio_options=list(audio.values()), subtitle_options=self._subtitle_options(payload), availability=payload.get("availability"), age_restricted=bool(payload.get("age_limit", 0) >= 18), is_private=payload.get("availability") == "private", is_live=bool(payload.get("is_live") or payload.get("live_status") == "is_live"), is_playlist=False, has_drm=bool(payload.get("has_drm")), categories=[str(value) for value in payload.get("categories") or []], tags=[str(value) for value in payload.get("tags") or []])

    @staticmethod
    def _has_audio(item: dict[str, Any], audio_codec: str | None = None) -> bool:
        marker = item.get("has_audio", item.get("audio_available", False))
        audio_extension = str(item.get("audio_ext") or "").strip().lower()
        return marker is True or marker in (1, "1", "true", "True") or (audio_extension != "" and audio_extension != "none") or str(audio_codec or "none").lower() != "none"

    @staticmethod
    def _codec(item: dict[str, Any], media_type: str) -> str:
        keys = ("vcodec", "video_codec") if media_type == "video" else ("acodec", "audio_codec")
        for key in keys:
            value = str(item.get(key) or "").strip()
            if value and value.lower() != "none":
                return value
        return "none"

    @staticmethod
    def _subtitle_options(payload: dict[str, Any]) -> list[dict[str, Any]]:
        options = []
        for source_type, languages in (("manual", payload.get("subtitles") or {}), ("automatic", payload.get("automatic_captions") or {})):
            for language, tracks in languages.items() if isinstance(languages, dict) else []:
                extensions = {str(track.get("ext", "")).lower() for track in tracks if isinstance(track, dict)}
                extensions = {extension for extension in extensions if extension in {"srt", "vtt"}}
                if not extensions:
                    continue
                language_name = next((str(track.get("name") or track.get("language")) for track in tracks if isinstance(track, dict) and (track.get("name") or track.get("language"))), str(language).upper())
                for extension in sorted(extensions | {"txt"}):
                    options.append({"value": f"{language}__{source_type}__{extension}", "language": str(language), "language_name": language_name, "source_type": source_type, "source_label": "Automatic captions" if source_type == "automatic" else "Manual captions", "extension": extension, "label": f"{language_name} · {extension.upper()} · {'Auto' if source_type == 'automatic' else 'Manual'}"})
        return options

    @staticmethod
    def _platform_name(value: Any) -> str:
        normalized = str(value or "Unknown").lower().replace("_", "").replace("-", "")
        names = {
            "youtube": "YouTube",
            "youtubetab": "YouTube",
            "instagram": "Instagram",
            "tiktok": "TikTok",
            "facebook": "Facebook",
            "vimeo": "Vimeo",
            "dailymotion": "Dailymotion",
            "reddit": "Reddit",
            "twitter": "X",
        }

        return names.get(normalized, str(value or "Unknown"))

    @staticmethod
    def _resolution_badge(height: int) -> str | None:
        if height < 720:
            return None
        if height < 1080:
            return "HD"
        if height < 1440:
            return "FHD"
        known = {1440: "2K", 2160: "4K", 2880: "5K", 3240: "6K", 3780: "7K", 4320: "8K", 4860: "9K", 5400: "10K", 6480: "12K", 7560: "14K", 8640: "16K"}
        if height in known:
            return known[height]
        return f"{max(2, round(height / 540))}K"

    @staticmethod
    def _duration_label(value: Any) -> str | None:
        if not isinstance(value, (int, float)):
            return None
        seconds = max(0, int(value))
        return f"{seconds // 60}:{seconds % 60:02d}"


class ExtractorRegistry:
    def __init__(self, adapter: ExtractorAdapter, allowed_domains: set[str]):
        self.adapter = adapter
        self.allowed_domains = allowed_domains

    def supports(self, host: str) -> bool:
        normalized = host.lower().removeprefix("www.")
        return any(normalized == domain or normalized.endswith(f".{domain}") for domain in self.allowed_domains)

    def get(self, host: str) -> ExtractorAdapter:
        if not self.supports(host):
            raise EngineError("That source is not enabled yet.", "unsupported_platform")
        return self.adapter
