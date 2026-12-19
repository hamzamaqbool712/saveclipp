<?php

namespace App\Services;

use Illuminate\Support\Str;

class VideoUrlNormalizer
{
    private const TRACKING_PARAMETERS = [
        'app', 'fbclid', 'feature', 'gclid', 'igshid', 'index', 'ref', 'ref_src', 'si',
        'start_radio',
        'utm_campaign', 'utm_content', 'utm_medium', 'utm_source', 'utm_term',
    ];

    public function normalize(string $url): string
    {
        $url = preg_replace('/\s+/', '', trim($url)) ?? '';
        $parts = parse_url($url);

        if ($url === '' || ! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return $url;
        }

        $host = Str::lower(rtrim((string) $parts['host'], '.'));
        if ($this->isPlaylistUrl($url)) {
            return $this->withoutTrackingParameters($parts, $host);
        }
        $youtubeVideoId = $this->youtubeVideoId($host, (string) ($parts['path'] ?? ''), $parts['query'] ?? '');

        if ($youtubeVideoId !== null) {
            return 'https://www.youtube.com/watch?v='.$youtubeVideoId;
        }

        return $this->withoutTrackingParameters($parts, $host);
    }

    public function sourceIdentity(string $url): string
    {
        $normalized = $this->normalize($url);
        $parts = parse_url($normalized);
        if (! is_array($parts)) {
            return Str::lower($normalized);
        }

        $host = Str::lower(rtrim((string) ($parts['host'] ?? ''), '.'));
        if ($this->isPlaylistUrl($normalized)) {
            return 'playlist:'.$normalized;
        }
        $youtubeVideoId = $this->youtubeVideoId($host, (string) ($parts['path'] ?? ''), $parts['query'] ?? '');

        return $youtubeVideoId ? 'youtube:'.$youtubeVideoId : $normalized;
    }

    public function isLikelyMediaUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! in_array(Str::lower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true) || empty($parts['host'])) {
            return false;
        }

        $host = Str::lower(rtrim((string) $parts['host'], '.'));
        $path = trim((string) ($parts['path'] ?? ''), '/');
        $segments = array_values(array_filter(explode('/', $path), static fn (string $segment): bool => $segment !== ''));
        parse_str(is_array($parts['query'] ?? null) ? http_build_query($parts['query']) : (string) ($parts['query'] ?? ''), $query);

        if ($host === 'youtu.be' || $host === 'youtube.com' || Str::endsWith($host, '.youtube.com')) {
            if ($this->isPlaylistUrl($url)) {
                return true;
            }

            return $this->youtubeVideoId($host, (string) ($parts['path'] ?? ''), $parts['query'] ?? '') !== null;
        }

        if ($segments === []) {
            return false;
        }

        $first = Str::lower($segments[0]);
        if (in_array($first, ['search', 'results', 'explore', 'discover', 'home', 'feed', 'category', 'categories', 'tag', 'tags', 'topics', 'channel', 'channels', 'profile', 'profiles', 'user', 'users', 'settings', 'about'], true)) {
            return false;
        }

        if (Str::contains($host, 'instagram.com')) {
            return in_array($first, ['p', 'reel', 'reels', 'tv'], true) && isset($segments[1]);
        }

        if (Str::contains($host, 'tiktok.com')) {
            return (isset($segments[1]) && Str::lower($segments[1]) === 'video' && isset($segments[2])) || ($first === 'video' && isset($segments[1]));
        }

        if (Str::contains($host, 'facebook.com') || $host === 'fb.watch') {
            return isset($query['v']) || in_array($first, ['watch', 'reel', 'reels', 'videos', 'video', 'story', 'share'], true) && isset($segments[1]);
        }

        if (Str::contains($host, 'x.com') || Str::contains($host, 'twitter.com')) {
            return isset($segments[2]) && Str::lower($segments[1]) === 'status';
        }

        if (Str::contains($host, 'pinterest.com')) {
            return $first === 'pin' && isset($segments[1]);
        }

        if (Str::contains($host, 'reddit.com')) {
            return in_array($first, ['r', 'user'], true) && in_array('comments', array_map(Str::lower(...), $segments), true);
        }

        return ! in_array($first, ['playlist', 'playlists', 'album', 'albums'], true) || $this->isPlaylistUrl($url);
    }

    public function isPlaylistUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['host'])) {
            return false;
        }

        $host = Str::lower(rtrim((string) $parts['host'], '.'));
        $path = trim((string) ($parts['path'] ?? ''), '/');
        parse_str((string) ($parts['query'] ?? ''), $query);

        if ($host === 'youtu.be' || $host === 'youtube.com' || Str::endsWith($host, '.youtube.com')) {
            return filled($query['list'] ?? null);
        }

        return in_array(Str::lower(Str::before($path, '/')), ['playlist', 'playlists', 'album', 'albums'], true);
    }

    public function playlistId(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return null;
        }

        parse_str((string) ($parts['query'] ?? ''), $query);
        $id = $query['list'] ?? null;

        return is_string($id) && preg_match('/^[A-Za-z0-9_-]+$/', $id) === 1 ? $id : null;
    }

    public function isDynamicMixUrl(string $url): bool
    {
        $playlistId = $this->playlistId($url);

        return $playlistId !== null && Str::startsWith(Str::upper($playlistId), 'RD');
    }

    public static function matchesDomain(string $host, string $domain): bool
    {
        $host = Str::lower(rtrim($host, '.'));
        $domain = Str::lower(ltrim(rtrim($domain, '.'), '.'));

        if ($domain === 'youtube.com' && $host === 'youtu.be') {
            return true;
        }

        return $host === $domain || Str::endsWith($host, '.'.$domain);
    }

    private function youtubeVideoId(string $host, string $path, string|array $query): ?string
    {
        $isYoutubeHost = $host === 'youtu.be' || $host === 'youtube.com' || Str::endsWith($host, '.youtube.com');
        if (! $isYoutubeHost) {
            return null;
        }

        parse_str(is_array($query) ? http_build_query($query) : $query, $parameters);
        if (isset($parameters['v']) && is_string($parameters['v']) && preg_match('/^[A-Za-z0-9_-]{6,}$/', $parameters['v'])) {
            return $parameters['v'];
        }

        $segments = array_values(array_filter(explode('/', trim($path, '/'))));
        if ($host === 'youtu.be' && isset($segments[0])) {
            return $this->validVideoId($segments[0]);
        }

        if (isset($segments[1]) && in_array(Str::lower($segments[0]), ['embed', 'live', 'shorts'], true)) {
            return $this->validVideoId($segments[1]);
        }

        return null;
    }

    private function validVideoId(string $value): ?string
    {
        return preg_match('/^[A-Za-z0-9_-]{6,}$/', $value) === 1 ? $value : null;
    }

    /** @param array<string, mixed> $parts */
    private function withoutTrackingParameters(array $parts, string $host): string
    {
        parse_str((string) ($parts['query'] ?? ''), $parameters);
        if (in_array($host, ['youtube.com', 'youtu.be'], true) || Str::endsWith($host, '.youtube.com')) {
            $parameters = array_filter([
                'v' => $parameters['v'] ?? null,
                'list' => $parameters['list'] ?? null,
            ], static fn (mixed $value): bool => is_string($value) && $value !== '');
        }
        foreach (array_keys($parameters) as $key) {
            if (in_array(Str::lower((string) $key), self::TRACKING_PARAMETERS, true)) {
                unset($parameters[$key]);
            }
        }

        $scheme = Str::lower((string) ($parts['scheme'] ?? 'https'));
        $authority = $host;
        if (isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true)) {
            $authority .= ':'.$parts['port'];
        }
        $query = http_build_query($parameters);

        return $scheme.'://'.$authority.(string) ($parts['path'] ?? '')
            .($query !== '' ? '?'.$query : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }
}
