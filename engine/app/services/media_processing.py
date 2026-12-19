import json
import shutil
import subprocess
from pathlib import Path
from typing import Any

from ..errors import EngineError


class MediaProcessingService:
    FORMATS = {"mp4", "webm", "mp3", "srt", "vtt", "txt"}

    def validate_format(self, output_format: str) -> None:
        if output_format not in self.FORMATS:
            raise EngineError("That output format is not supported.", "unsupported_format")

    def apply_audio_settings(self, filename: str, output_format: str, bitrate: int | None, sample_rate: int | None, channels: int | None, normalize: bool, progress: Any) -> str:
        if output_format != "mp3" or not any((sample_rate, channels, normalize)):
            return filename

        ffmpeg = shutil.which("ffmpeg")
        if not ffmpeg:
            raise EngineError("FFmpeg is not installed on the download engine.", "ffmpeg_unavailable", 503)

        source = Path(filename)
        target = source.with_name(f"{source.stem}.settings.mp3")
        arguments = [ffmpeg, "-y", "-i", str(source), "-vn", "-c:a", "libmp3lame", "-b:a", f"{max(32, bitrate or 192)}k"]
        if sample_rate:
            arguments.extend(["-ar", str(sample_rate)])
        if channels:
            arguments.extend(["-ac", str(channels)])
        if normalize:
            arguments.extend(["-af", "loudnorm=I=-16:TP=-1.5:LRA=11"])
        arguments.append(str(target))
        result = subprocess.run(arguments, capture_output=True, text=True, timeout=900, check=False)
        if result.returncode != 0 or not target.is_file() or target.stat().st_size < 1:
            target.unlink(missing_ok=True)
            raise EngineError("FFmpeg could not apply the selected audio settings.", "ffmpeg_failure", 502)
        source.unlink(missing_ok=True)
        progress({"status": "finished", "downloaded_bytes": target.stat().st_size, "total_bytes": target.stat().st_size})

        return str(target)

    def validate_file(self, filename: str, output_format: str, expected_bitrate: int | None = None) -> dict[str, Any]:
        path = Path(filename)
        if not path.is_file() or path.stat().st_size < 1:
            raise EngineError("The download did not produce a media file.", "file_invalid", 502)

        if output_format in {"srt", "vtt", "txt"}:
            try:
                if not path.read_text(encoding="utf-8", errors="replace").strip():
                    raise EngineError("The subtitle file is empty.", "file_invalid", 502)
            except OSError as exc:
                raise EngineError("The subtitle file could not be read.", "file_invalid", 502) from exc
            return {"format": output_format, "duration": None, "size": path.stat().st_size, "streams": []}

        ffprobe = shutil.which("ffprobe")
        if not ffprobe:
            raise EngineError("FFprobe is not installed on the download engine.", "media_validator_unavailable", 503)

        result = subprocess.run(
            [
                ffprobe,
                "-v", "error",
                "-show_entries", "format=format_name,duration,bit_rate:stream=index,codec_type,codec_name,width,height,bit_rate",
                "-of", "json",
                str(path),
            ],
            capture_output=True,
            text=True,
            timeout=30,
            check=False,
        )
        if result.returncode != 0:
            raise EngineError("The downloaded media failed validation.", "file_invalid", 502)
        try:
            probe = json.loads(result.stdout)
        except json.JSONDecodeError as exc:
            raise EngineError("The downloaded media returned invalid metadata.", "file_invalid", 502) from exc

        format_name = str(probe.get("format", {}).get("format_name", "")).lower()
        streams = [stream for stream in probe.get("streams", []) if isinstance(stream, dict)]
        audio_streams = [stream for stream in streams if stream.get("codec_type") == "audio"]
        video_streams = [stream for stream in streams if stream.get("codec_type") == "video"]
        if output_format == "mp3" and ("mp3" not in format_name or not any(stream.get("codec_name") == "mp3" for stream in audio_streams)):
            raise EngineError("The requested MP3 output is not a valid MP3 file.", "file_invalid", 502)
        if output_format == "mp3" and expected_bitrate:
            actual_bitrate = int((audio_streams[0].get("bit_rate") or probe.get("format", {}).get("bit_rate") or 0))
            if actual_bitrate < 1 or abs(actual_bitrate - expected_bitrate * 1000) > expected_bitrate * 1000 * 0.25:
                raise EngineError("The completed MP3 bitrate does not match the requested output bitrate.", "file_invalid", 502)
        if output_format == "mp4" and ("mp4" not in format_name or not video_streams or not audio_streams):
            raise EngineError("The requested MP4 output does not contain playable audio and video.", "file_invalid", 502)
        if output_format == "webm" and ("webm" not in format_name or not video_streams):
            raise EngineError("The requested WebM output is not a valid video file.", "file_invalid", 502)

        return {
            "format": format_name,
            "duration": probe.get("format", {}).get("duration"),
            "size": path.stat().st_size,
            "streams": streams,
        }
