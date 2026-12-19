<?php

namespace App\Services;

use Illuminate\Support\Str;

class PlatformLogoService
{
    /** @var array<string, string> */
    private const DEFAULT_LOGOS = [
        'youtube.com' => '/assets/platforms/youtube.svg',
        'instagram.com' => '/assets/platforms/instagram.svg',
        'tiktok.com' => '/assets/platforms/tiktok.svg',
        'facebook.com' => '/assets/platforms/facebook.svg',
        'x.com' => '/assets/platforms/x.svg',
        'vimeo.com' => '/assets/platforms/vimeo.svg',
        'dailymotion.com' => '/assets/platforms/dailymotion.svg',
        'reddit.com' => '/assets/platforms/reddit.svg',
        'pinterest.com' => '/assets/platforms/pinterest.svg',
        'twitch.tv' => '/assets/platforms/twitch.svg',
        'soundcloud.com' => '/assets/platforms/soundcloud.svg',
        'rumble.com' => '/assets/platforms/rumble.svg',
        'bilibili.com' => '/assets/platforms/bilibili.svg',
        'snapchat.com' => '/assets/platforms/snapchat.svg',
        'threads.net' => '/assets/platforms/threads.svg',
        'tumblr.com' => '/assets/platforms/tumblr.svg',
        'vk.com' => '/assets/platforms/vk.svg',
        'streamable.com' => '/assets/platforms/streamable.svg',
        'mixcloud.com' => '/assets/platforms/mixcloud.svg',
        'bandcamp.com' => '/assets/platforms/bandcamp.svg',
        'flickr.com' => '/assets/platforms/flickr.svg',
        'archive.org' => '/assets/platforms/internet-archive.svg',
        'ted.com' => '/assets/platforms/ted.svg',
        'peertube.social' => '/assets/platforms/peertube.svg',
        'odysee.com' => '/assets/platforms/odysee.svg',
        'nicovideo.jp' => '/assets/platforms/niconico.svg',
        'likee.video' => '/assets/platforms/likee.svg',
        'bsky.app' => '/assets/platforms/bluesky.svg',
        'linkedin.com' => '/assets/platforms/linkedin.svg',
        'loom.com' => '/assets/platforms/loom.svg',
        'wistia.com' => '/assets/platforms/wistia.svg',
        'brightcove.com' => '/assets/platforms/brightcove.svg',
        'kuaishou.com' => '/assets/platforms/kuaishou.svg',
        'douyin.com' => '/assets/platforms/douyin.svg',
        'weibo.com' => '/assets/platforms/weibo.svg',
        'rutube.ru' => '/assets/platforms/rutube.svg',
        'kick.com' => '/assets/platforms/kick.svg',
    ];

    /**
     * Resolve the administrator-selected logo first, then the verified local brand asset.
     */
    public function resolve(mixed $platform): ?string
    {
        $customLogo = $this->storedLogoPath($platform);
        if ($customLogo !== '') {
            return $customLogo;
        }

        return $this->defaultFor($platform);
    }

    /**
     * Resolve only the local default asset, ignoring a stored custom upload.
     */
    public function defaultFor(mixed $platform): ?string
    {
        foreach ($this->keys($platform) as $key) {
            if (($default = self::DEFAULT_LOGOS[$key] ?? null) !== null) {
                return $default;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function keys(mixed $platform): array
    {
        $values = [
            data_get($platform, 'domain'),
            data_get($platform, 'backend_key'),
            data_get($platform, 'extractor_key'),
            data_get($platform, 'tone'),
            data_get($platform, 'name'),
        ];
        foreach ((array) data_get($platform, 'domain_aliases', []) as $alias) {
            $values[] = $alias;
        }

        return collect($values)
            ->filter(fn (mixed $value): bool => is_string($value) && trim($value) !== '')
            ->map(fn (string $value): string => $this->normalize($value))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function normalize(string $value): string
    {
        $value = Str::lower(trim($value));
        $value = preg_replace('/^https?:\/\//', '', $value) ?: $value;
        $value = preg_replace('/^www\./', '', $value) ?: $value;
        $value = trim($value, ' ./');

        return match (Str::slug($value)) {
            'youtube', 'youtu.be', 'youtu-be' => 'youtube.com',
            'instagram' => 'instagram.com',
            'tiktok' => 'tiktok.com',
            'facebook', 'fb' => 'facebook.com',
            'twitter', 'x-twitter' => 'x.com',
            'vimeo' => 'vimeo.com',
            'daily', 'dailymotion', 'daily-motion' => 'dailymotion.com',
            'archive', 'internet-archive', 'internetarchive' => 'archive.org',
            'peertube', 'peer-tube' => 'peertube.social',
            'niconico' => 'nicovideo.jp',
            'bluesky' => 'bsky.app',
            default => $value,
        };
    }

    private function storedLogoPath(mixed $platform): string
    {
        $path = is_object($platform) && method_exists($platform, 'getRawOriginal')
            ? trim((string) $platform->getRawOriginal('logo_path'))
            : trim((string) data_get($platform, 'logo_path', ''));

        return Str::startsWith($path, ['/images/platforms/', 'images/platforms/']) ? '' : $path;
    }
}
