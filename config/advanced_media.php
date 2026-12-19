<?php

return [
    'ffmpeg_binary' => env('VIDDOWNLOADER_FFMPEG_BINARY', config('viddownloader.media.ffmpeg_binary', 'ffmpeg')),
    'ffprobe_binary' => env('VIDDOWNLOADER_FFPROBE_BINARY', config('viddownloader.media.ffprobe_binary', 'ffprobe')),
    'ffmpeg_timeout' => (int) env('VIDDOWNLOADER_ADVANCED_FFMPEG_TIMEOUT', 3600),
    'ffprobe_timeout' => (int) env('VIDDOWNLOADER_ADVANCED_FFPROBE_TIMEOUT', 60),
    'remote_timeout' => (int) env('VIDDOWNLOADER_ADVANCED_REMOTE_TIMEOUT', 120),
    'max_upload_bytes' => (int) env('VIDDOWNLOADER_ADVANCED_MAX_UPLOAD_BYTES', 1073741824),
    'retention_hours' => (int) env('VIDDOWNLOADER_ADVANCED_RETENTION_HOURS', 24),
    'stale_queue_seconds' => (int) env('VIDDOWNLOADER_ADVANCED_STALE_QUEUE_SECONDS', 120),
    'allowed_input_extensions' => ['mp4', 'm4v', 'mov', 'mkv', 'webm', 'avi', 'mpeg', 'mpg', 'mp3', 'wav', 'aac', 'm4a', 'flac', 'ogg', 'opus', 'srt', 'vtt', 'ass'],
];
