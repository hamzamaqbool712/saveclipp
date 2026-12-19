<?php

namespace App\Services;

use App\Models\DownloadErrorLog;
use Illuminate\Http\Request;

class DownloadErrorLogger
{
    public function record(Request $request, string $url, string $platform, array $error, string $context, ?string $message = null, ?int $status = null): void
    {
        DownloadErrorLog::create([
            'user_id' => auth('web')->id(),
            'url' => $this->redactUrl($url),
            'source_platform' => $platform ?: (string) (parse_url($url, PHP_URL_HOST) ?: 'Unknown source'),
            'error_code' => $error['code'] ?? 'temporary_server_error',
            'context' => $context,
            'message' => $message ?: ($error['description'] ?? 'Download error'),
            'metadata' => [
                'retryable' => (bool) ($error['retryable'] ?? false),
                'status' => $status,
            ],
            'ip_address' => $request->ip(),
        ]);
    }

    private function redactUrl(string $url): string
    {
        $parts = parse_url($url) ?: [];

        return ($parts['scheme'] ?? 'https').'://'.preg_replace('/^www\./i', '', (string) ($parts['host'] ?? '')).rtrim((string) ($parts['path'] ?? ''), '/');
    }
}
