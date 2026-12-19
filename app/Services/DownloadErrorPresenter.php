<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DownloadErrorPresenter
{
    /** @return array<string, array<string, mixed>> */
    public static function defaults(): array
    {
        return [
            'invalid_media_url' => ['title' => 'Invalid Media Link', 'description' => 'This link points to a website rather than an individual video or audio file. Please copy a direct media link and try again.', 'icon' => 'link-2-off', 'badge' => 'Invalid media link', 'action_label' => 'Try Another Link', 'help_message' => 'Open the video you want to download, copy its link and paste it above.', 'contact_support' => false, 'retryable' => false],
            'invalid_url' => ['title' => 'That link could not be used', 'description' => 'Enter a valid public video URL and try again.', 'icon' => 'link-2-off', 'badge' => 'Invalid URL', 'action_label' => 'Try Another Link', 'help_message' => 'Use a complete http or https link to a public video.', 'contact_support' => false, 'retryable' => false],
            'unsupported_platform' => ['title' => 'This platform is not supported', 'description' => 'This source is not enabled for downloads yet.', 'icon' => 'video-off', 'badge' => 'Not supported', 'action_label' => 'Supported Platforms', 'help_message' => 'Choose a platform from the supported-sites list and try again.', 'contact_support' => false, 'retryable' => false],
            'private_video' => ['title' => 'This video is private', 'description' => 'Private videos cannot be accessed or downloaded without authorized public access.', 'icon' => 'lock-keyhole', 'badge' => 'Private', 'action_label' => 'Try Another Link', 'help_message' => 'Try a public video link that is available to viewers in your region.', 'contact_support' => true, 'retryable' => false],
            'source_authentication_required' => ['title' => 'This source requires authorization', 'description' => 'The source asked for an authorized platform session. This service cannot bypass platform authentication.', 'icon' => 'shield-alert', 'badge' => 'Authorization required', 'action_label' => 'Try Another Link', 'help_message' => 'Use a public authorized source or configure an authorized engine session.', 'contact_support' => false, 'retryable' => false],
            'restricted_video' => ['title' => 'This video is not available for download', 'description' => 'The video is restricted by its owner or by the active content rules.', 'icon' => 'shield-ban', 'badge' => 'Restricted', 'action_label' => 'Try Another Link', 'help_message' => 'Try a different public video link or contact support if you believe this is incorrect.', 'contact_support' => true, 'retryable' => false],
            'dynamic_mix_unsupported' => ['title' => 'YouTube Mix could not be loaded', 'description' => 'The current Mix could not be retrieved as a playlist snapshot. Try again; if it remains unavailable, use a standard playlist link.', 'icon' => 'list-x', 'badge' => 'Mix unavailable', 'action_label' => 'Try Again', 'help_message' => 'The current Mix is evaluated from the authorized source and may change between attempts.', 'contact_support' => false, 'retryable' => true],
            'deleted_video' => ['title' => 'This video is unavailable', 'description' => 'The source reported that this video was deleted, removed or is no longer available.', 'icon' => 'file-x-2', 'badge' => 'Unavailable', 'action_label' => 'Try Another Link', 'help_message' => 'Check the original source and try another public video.', 'contact_support' => false, 'retryable' => false],
            'age_restricted' => ['title' => 'This video is age-restricted', 'description' => 'Age-restricted content cannot be processed by this downloader.', 'icon' => 'shield-alert', 'badge' => 'Age restricted', 'action_label' => 'Try Another Link', 'help_message' => 'Choose a public video that is available without an age gate.', 'contact_support' => true, 'retryable' => false],
            'banned_url' => ['title' => 'This link is blocked', 'description' => 'This website or URL has been blocked by the administrator or active safety policy.', 'icon' => 'ban', 'badge' => 'Blocked', 'action_label' => 'Try Another Link', 'help_message' => 'Use a different authorized source. Restrictions cannot be bypassed.', 'contact_support' => true, 'retryable' => false],
            'drm_protected' => ['title' => 'This video is DRM-protected', 'description' => 'DRM-protected media cannot be downloaded or decrypted by this service.', 'icon' => 'shield-lock', 'badge' => 'DRM protected', 'action_label' => 'Try Another Link', 'help_message' => 'Choose media that is authorized for download and does not require DRM playback.', 'contact_support' => true, 'retryable' => false],
            'format_unavailable' => ['title' => 'No compatible download format was found', 'description' => 'The authorized source did not return a format supported by this installation.', 'icon' => 'file-warning', 'badge' => 'Format unavailable', 'action_label' => 'Try Another Link', 'help_message' => 'Try another source or choose a video with a supported stream.', 'contact_support' => true, 'retryable' => false],
            'quality_unavailable' => ['title' => 'That quality is no longer available', 'description' => 'The source did not provide the selected quality when processing started. Choose another available quality and try again.', 'icon' => 'sliders-horizontal', 'badge' => 'Quality unavailable', 'action_label' => 'Choose another quality', 'help_message' => 'Available qualities can change between analysis and download.', 'contact_support' => false, 'retryable' => false],
            'file_size_limit' => ['title' => 'File size limit exceeded', 'description' => 'This media is larger than the configured limit for your account or the downloader.', 'icon' => 'file-warning', 'badge' => 'File too large', 'action_label' => 'Choose another quality', 'help_message' => 'Choose a smaller available quality or a shorter authorized source.', 'contact_support' => false, 'retryable' => false],
            'processing_timeout' => ['title' => 'Processing timed out', 'description' => 'The authorized media took longer than the configured processing limit. Try another available quality or retry later.', 'icon' => 'timer-off', 'badge' => 'Processing timeout', 'action_label' => 'Try Again', 'help_message' => 'Long videos and conversions may need a lower quality.', 'contact_support' => false, 'retryable' => true],
            'ffmpeg_failure' => ['title' => 'Media conversion failed', 'description' => 'The selected audio/video streams could not be merged or converted by FFmpeg.', 'icon' => 'wrench', 'badge' => 'Conversion failed', 'action_label' => 'Choose another quality', 'help_message' => 'Try a quality with a compatible source stream.', 'contact_support' => true, 'retryable' => false],
            'engine_unavailable' => ['title' => 'Video processing is temporarily unavailable', 'description' => 'The video processing service is offline or restarting. No download was started.', 'icon' => 'server-off', 'badge' => 'Processing service unavailable', 'action_label' => 'Try Again', 'help_message' => 'Please try again shortly.', 'contact_support' => false, 'retryable' => true],
            'engine_authentication_failed' => ['title' => 'Video processing is temporarily unavailable', 'description' => 'The processing service could not authenticate this request.', 'icon' => 'shield-alert', 'badge' => 'Configuration error', 'action_label' => 'Try Again', 'help_message' => 'Please try again shortly or contact support.', 'contact_support' => true, 'retryable' => true],
            'dependency_missing' => ['title' => 'Video processing is temporarily unavailable', 'description' => 'A required media-processing dependency is not available.', 'icon' => 'wrench', 'badge' => 'Dependency unavailable', 'action_label' => 'Try Again', 'help_message' => 'Please try again shortly or contact support.', 'contact_support' => true, 'retryable' => true],
            'source_network_error' => ['title' => 'The source could not be reached', 'description' => 'The authorized source did not respond while the video was being analyzed.', 'icon' => 'cloud-off', 'badge' => 'Source unavailable', 'action_label' => 'Try Again', 'help_message' => 'Please try again shortly.', 'contact_support' => false, 'retryable' => true],
            'source_rate_limited' => ['title' => 'The source is temporarily rate-limited', 'description' => 'The authorized source asked us to slow down requests.', 'icon' => 'timer-reset', 'badge' => 'Source rate limit', 'action_label' => 'Try Again', 'help_message' => 'Wait a moment before trying again.', 'contact_support' => false, 'retryable' => true],
            'network_error' => ['title' => 'The video service could not be reached', 'description' => 'The source or processing service did not respond in time.', 'icon' => 'wifi-off', 'badge' => 'Network error', 'action_label' => 'Try Again', 'help_message' => 'Check your connection and try again in a moment.', 'contact_support' => false, 'retryable' => true],
            'rate_limited' => ['title' => 'Please try again shortly', 'description' => 'The source or downloader is temporarily rate-limited.', 'icon' => 'timer-reset', 'badge' => 'Temporarily limited', 'action_label' => 'Try Again', 'help_message' => 'Wait a moment before retrying so the source can accept the request.', 'contact_support' => false, 'retryable' => true],
            'processing_failure' => ['title' => 'The download could not be completed', 'description' => 'The authorized media could not be prepared at the requested quality.', 'icon' => 'triangle-alert', 'badge' => 'Processing failed', 'action_label' => 'Try Again', 'help_message' => 'Retry once. If the problem continues, try another quality or contact support.', 'contact_support' => true, 'retryable' => true],
            'temporary_server_error' => ['title' => 'The service is temporarily unavailable', 'description' => 'The downloader encountered a temporary server problem.', 'icon' => 'server-crash', 'badge' => 'Temporary error', 'action_label' => 'Try Again', 'help_message' => 'Please try again shortly. No file was marked as completed.', 'contact_support' => false, 'retryable' => true],
        ];
    }

    /** @return array<string, mixed> */
    public function present(string $message, string $context = 'analysis', ?string $explicitCode = null): array
    {
        $code = $this->classify($message, $context, $explicitCode);
        $defaults = self::defaults()[$code] ?? self::defaults()['temporary_server_error'];
        $configured = $this->configured()[$code] ?? [];
        $error = array_merge($defaults, is_array($configured) ? $configured : []);

        return array_merge($error, ['code' => $code]);
    }

    public function classify(string $message, string $context = 'analysis', ?string $explicitCode = null): string
    {
        if ($explicitCode && array_key_exists($explicitCode, self::defaults())) {
            return $explicitCode;
        }

        $value = Str::lower($message);
        if (Str::contains($value, ['sign in to confirm', 'not a bot', 'cookies-from-browser', 'platform session', 'requires an authorized'])) {
            return 'source_authentication_required';
        }
        if (Str::contains($value, ['dynamic youtube mix', 'dynamic mix'])) {
            return 'dynamic_mix_unsupported';
        }
        if (Str::contains($value, ['invalid', 'enter a public', 'enter a valid', 'private network', 'reserved network', 'could not be resolved'])) {
            return 'invalid_url';
        }
        if (Str::contains($value, ['unsupported', 'not enabled'])) {
            return 'unsupported_platform';
        }
        if (Str::contains($value, ['prohibited website', 'prohibited video', 'administrator', 'blocked website', 'blocked url'])) {
            return 'banned_url';
        }
        if (Str::contains($value, ['private video', 'video is private'])) {
            return 'private_video';
        }
        if (Str::contains($value, ['age-restricted', 'age restricted', 'mature'])) {
            return 'age_restricted';
        }
        if (Str::contains($value, ['drm', 'protected content'])) {
            return 'drm_protected';
        }
        if (Str::contains($value, ['engine is unavailable', 'video processing is temporarily unavailable', 'processing service'])) {
            return 'engine_unavailable';
        }
        if (Str::contains($value, ['requested quality', 'quality is no longer', 'requested format', 'format is not available'])) {
            return 'quality_unavailable';
        }
        if (Str::contains($value, ['file size', 'output size', 'larger than', 'exceeds the output'])) {
            return 'file_size_limit';
        }
        if (Str::contains($value, ['could not merge', 'conversion failed', 'conversion error'])) {
            return 'ffmpeg_failure';
        }
        if (Str::contains($value, ['timed out', 'timeout', 'time limit'])) {
            return 'processing_timeout';
        }
        if (Str::contains($value, ['network', 'failed to fetch', 'connection'])) {
            return 'network_error';
        }
        if (Str::contains($value, ['removed', 'deleted', 'unavailable'])) {
            return 'deleted_video';
        }
        if (Str::contains($value, ['restricted', 'not permitted', 'prohibited'])) {
            return 'restricted_video';
        }
        if (Str::contains($value, ['format', 'downloadable', 'compatible'])) {
            return 'format_unavailable';
        }
        if (Str::contains($value, ['rate', 'daily download limit', 'queue is currently', 'capacity'])) {
            return 'rate_limited';
        }
        if ($context === 'download' || Str::contains($value, ['processing', 'ffmpeg', 'media file', 'download failed'])) {
            return 'processing_failure';
        }

        return 'temporary_server_error';
    }

    /** @return array<string, mixed> */
    private function configured(): array
    {
        if (! Schema::hasTable('site_settings')) {
            return [];
        }

        $raw = SiteSetting::query()->where('key', 'download_error_messages')->value('value');

        return is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
    }
}
