<?php

return [
    'enabled' => (bool) env('SAVECLIPP_ENGINE_ENABLED', false),
    'url' => env('SAVECLIPP_ENGINE_URL', ''),
    'secret' => env('SAVECLIPP_ENGINE_SECRET', ''),
    'connect_timeout' => (int) env('SAVECLIPP_ENGINE_CONNECT_TIMEOUT', 3),
    'timeout' => (int) env('SAVECLIPP_ENGINE_TIMEOUT', 15),
    'concurrent_fragments' => (int) env('VIDDOWNLOADER_CONCURRENT_FRAGMENTS', 8),
    'retry_limit' => (int) env('SAVECLIPP_ENGINE_RETRY_LIMIT', 2),
    'file_expiration' => (int) env('SAVECLIPP_ENGINE_FILE_EXPIRATION', 60),
    'stale_queue_seconds' => (int) env('SAVECLIPP_ENGINE_STALE_QUEUE_SECONDS', 120),
];
