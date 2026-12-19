<?php

namespace App\Services;

use App\Exceptions\VideoAnalysisException;
use App\Models\ContentRestrictionSetting;
use App\Models\RestrictedDomain;
use App\Models\RestrictedKeyword;
use App\Models\RestrictedVideoUrl;
use App\Models\RestrictionActivityLog;
use App\Models\SupportedSite;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ContentRestrictionService
{
    public const PUBLIC_MESSAGE = 'This website or video is restricted and cannot be processed.';

    /** @param array<string, mixed>|null $metadata */
    public function assertAllowed(string $url, ?array $metadata = null, ?bool $isSupported = null): void
    {
        if (! Schema::hasTable('content_restriction_settings')) {
            return;
        }

        $parts = parse_url($url) ?: [];
        $host = $this->normalizeHost((string) ($parts['host'] ?? ''));
        $normalized = $this->normalizeUrl($url);
        $this->assertAdministratorRestriction($url, $host, $normalized, $metadata);

        $settings = ContentRestrictionSetting::query()->first();
        if (! $settings?->enabled) {
            return;
        }

        if ($settings->block_prohibited_websites) {
            $domain = RestrictedDomain::query()->where('is_enabled', true)->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->get()->first(function (RestrictedDomain $item) use ($host): bool {
                return $host === $item->domain || ($item->include_subdomains && Str::endsWith($host, '.'.$item->domain));
            });
            if ($domain) {
                $this->deny($url, 'prohibited_website', $domain->reason ?: 'Website is restricted.');
            }
        }

        if ($settings->block_prohibited_urls && RestrictedVideoUrl::query()->where('is_enabled', true)->where('scope', 'video')->where('normalized_url', $normalized)->exists()) {
            $this->deny($url, 'prohibited_video_url', 'Video URL is restricted.');
        }

        if ($isSupported === null) {
            $isSupported = Schema::hasTable('supported_sites')
                ? SupportedSite::query()->where('is_enabled', true)->whereNull('archived_at')->get()->contains(fn (SupportedSite $site): bool => $site->matchesHost($host))
                : false;
        }
        if ($settings->block_unsupported && ! $isSupported) {
            $this->deny($url, 'unsupported_website', 'Website is not supported.');
        }

        if (! $metadata) {
            return;
        }

        $this->assertMetadataAllowed($url, $metadata, $settings);
    }

    public function normalizeHost(string $host): string
    {
        return Str::lower(trim(preg_replace('/^www\./i', '', $host) ?: ''));
    }

    public function normalizeUrl(string $url): string
    {
        $parts = parse_url(trim($url)) ?: [];
        $host = $this->normalizeHost((string) ($parts['host'] ?? ''));
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        $query = [];
        parse_str((string) ($parts['query'] ?? ''), $params);
        foreach (['v', 'video', 'video_id', 'id'] as $key) {
            if (isset($params[$key]) && is_scalar($params[$key])) {
                $query[$key] = (string) $params[$key];
            }
        }
        ksort($query);

        return $host.$path.($query ? '?'.http_build_query($query) : '');
    }

    /** @param array<string, mixed>|null $metadata */
    private function assertAdministratorRestriction(string $url, string $host, string $normalized, ?array $metadata): void
    {
        $active = RestrictedVideoUrl::query()
            ->where('is_enabled', true)
            ->where(function ($query): void {
                $query->whereNull('restriction_expires_at')->orWhere('restriction_expires_at', '>', now());
            });

        if ((clone $active)->where('scope', 'video')->where('normalized_url', $normalized)->exists()) {
            $this->deny($url, 'administrator_video_restriction', 'This video has been restricted by an administrator.');
        }

        if ((clone $active)->where('scope', 'domain')->where('normalized_url', $host)->exists()) {
            $this->deny($url, 'administrator_domain_restriction', 'This website has been restricted by an administrator.');
        }

        if (! $metadata) {
            return;
        }

        $creatorIdentifier = $this->creatorIdentifier($metadata);
        if ($creatorIdentifier !== null && (clone $active)->where('scope', 'channel')->where('creator_identifier', $creatorIdentifier)->exists()) {
            $this->deny($url, 'administrator_channel_restriction', 'This source channel has been restricted by an administrator.');
        }
    }

    /** @param array<string, mixed> $metadata */
    public function creatorIdentifier(array $metadata): ?string
    {
        foreach (['channel_id', 'creator_id', 'uploader_id', 'channel_url', 'creator_url'] as $key) {
            if (isset($metadata[$key]) && is_scalar($metadata[$key]) && trim((string) $metadata[$key]) !== '') {
                return Str::lower(trim((string) $metadata[$key]));
            }
        }

        return null;
    }

    /** @param array<string, mixed> $metadata */
    private function assertMetadataAllowed(string $url, array $metadata, ContentRestrictionSetting $settings): void
    {
        $availability = Str::lower((string) ($metadata['availability'] ?? ''));
        $categories = collect($metadata['categories'] ?? [])->map(fn ($value) => Str::lower((string) $value));
        $text = Str::lower(implode(' ', array_filter([
            $metadata['title'] ?? null,
            $metadata['description'] ?? null,
            is_array($metadata['tags'] ?? null) ? implode(' ', $metadata['tags']) : ($metadata['tags'] ?? null),
            $categories->implode(' '),
        ])));

        if ($settings->block_private && (($metadata['is_private'] ?? false) || Str::contains($availability, 'private'))) {
            $this->deny($url, 'private_video', 'Private video is not permitted.');
        }
        if ($settings->block_age_restricted && (($metadata['age_restricted'] ?? false) || Str::contains($availability, ['age_restricted', 'age-restricted', 'mature']))) {
            $this->deny($url, 'age_restricted', 'Age-restricted video is not permitted.');
        }
        if ($settings->block_live_streams && (($metadata['is_live'] ?? false) || ($metadata['live_status'] ?? null) === 'is_live')) {
            $this->deny($url, 'live_stream', 'Live streams are not permitted.');
        }
        if ($settings->block_playlists && (($metadata['is_playlist'] ?? false) || ($metadata['playlist_count'] ?? 0) > 1)) {
            $this->deny($url, 'playlist', 'Playlist downloads are not permitted.');
        }
        if ($settings->block_drm && ($metadata['has_drm'] ?? false)) {
            $this->deny($url, 'drm', 'DRM-protected content is not permitted.');
        }
        if ($settings->block_adult && (($metadata['is_adult'] ?? false) || $categories->contains(fn ($value) => Str::contains($value, ['adult', 'porn', 'sexual'])))) {
            $this->deny($url, 'adult_content', 'Adult content is not permitted.');
        }
        if ($settings->block_explicit && $categories->contains(fn ($value) => Str::contains($value, ['explicit', 'sexual']))) {
            $this->deny($url, 'explicit_content', 'Explicit content is not permitted.');
        }

        if ($settings->block_keywords) {
            foreach (RestrictedKeyword::query()->where('is_enabled', true)->get() as $keyword) {
                $matched = $keyword->match_type === 'exact'
                    ? preg_match('/(?<!\pL)'.preg_quote(Str::lower($keyword->keyword), '/').'(?!\pL)/u', $text)
                    : Str::contains($text, Str::lower($keyword->keyword));
                if ($matched) {
                    $this->deny($url, 'restricted_keyword', $keyword->reason ?: 'Metadata contains a restricted keyword.');
                }
            }
        }

        if ($settings->unclassifiable_policy === 'block' && ($metadata['moderation_status'] ?? null) === 'unclassifiable') {
            $this->deny($url, 'unclassifiable_content', 'Content could not be classified safely.');
        }
    }

    private function deny(string $url, string $type, string $reason): never
    {
        $parts = parse_url($url) ?: [];
        RestrictionActivityLog::create([
            'requested_host' => $this->normalizeHost((string) ($parts['host'] ?? '')),
            'requested_url' => $this->redactUrl($url),
            'restriction_type' => $type,
            'reason' => $reason,
            'user_id' => auth('web')->id() ?: auth('admin')->id(),
        ]);

        throw new VideoAnalysisException(self::PUBLIC_MESSAGE, codeName: match ($type) {
            'prohibited_website', 'prohibited_video_url', 'administrator_domain_restriction', 'administrator_video_restriction', 'administrator_channel_restriction' => 'banned_url',
            'private_video' => 'private_video',
            'age_restricted' => 'age_restricted',
            'drm' => 'drm_protected',
            default => 'restricted_video',
        });
    }

    private function redactUrl(string $url): string
    {
        $parts = parse_url($url) ?: [];

        return ($parts['scheme'] ?? 'https').'://'.$this->normalizeHost((string) ($parts['host'] ?? '')).rtrim((string) ($parts['path'] ?? ''), '/');
    }
}
