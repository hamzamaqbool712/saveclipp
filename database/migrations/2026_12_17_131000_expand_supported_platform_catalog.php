<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supported_sites', function (Blueprint $table): void {
            if (! Schema::hasColumn('supported_sites', 'extractor_key')) {
                $table->string('extractor_key')->nullable()->after('backend_key');
            }
            if (! Schema::hasColumn('supported_sites', 'domain_aliases')) {
                $table->json('domain_aliases')->nullable()->after('domain');
            }
            if (! Schema::hasColumn('supported_sites', 'is_verified')) {
                $table->boolean('is_verified')->default(false)->after('is_enabled');
            }
            if (! Schema::hasColumn('supported_sites', 'public_visible')) {
                $table->boolean('public_visible')->default(false)->after('is_verified');
            }
            if (! Schema::hasColumn('supported_sites', 'is_featured')) {
                $table->boolean('is_featured')->default(false)->after('public_visible');
            }
            if (! Schema::hasColumn('supported_sites', 'description')) {
                $table->text('description')->nullable()->after('compatibility_note');
            }
            if (! Schema::hasColumn('supported_sites', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('fallback_enabled');
            }
            if (! Schema::hasColumn('supported_sites', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('archived_at');
            }
        });

        $existing = DB::table('supported_sites')->pluck('domain')->all();
        if ($existing !== []) {
            DB::table('supported_sites')->whereIn('domain', $existing)->update([
                'is_verified' => true,
                'public_visible' => true,
                'verified_at' => now(),
            ]);
        }

        $catalog = [
            ['YouTube', 'youtube.com', 'youtube', 'Social Media'],
            ['Instagram', 'instagram.com', 'instagram', 'Social Media'],
            ['TikTok', 'tiktok.com', 'tiktok', 'Social Media'],
            ['Facebook', 'facebook.com', 'facebook', 'Social Media'],
            ['X (Twitter)', 'x.com', 'twitter', 'Social Media'],
            ['Vimeo', 'vimeo.com', 'vimeo', 'Video'],
            ['Dailymotion', 'dailymotion.com', 'dailymotion', 'Video'],
            ['Reddit', 'reddit.com', 'reddit', 'Social Media'],
            ['Pinterest', 'pinterest.com', 'pinterest', 'Social Media'],
            ['Twitch', 'twitch.tv', 'twitch', 'Streaming'],
            ['SoundCloud', 'soundcloud.com', 'soundcloud', 'Music & Audio'],
            ['Rumble', 'rumble.com', 'rumble', 'Video'],
            ['Bilibili', 'bilibili.com', 'bilibili', 'Video'],
            ['Snapchat', 'snapchat.com', 'snapchat', 'Social Media'],
            ['Threads', 'threads.net', 'threads', 'Social Media'],
            ['Tumblr', 'tumblr.com', 'tumblr', 'Social Media'],
            ['VK', 'vk.com', 'vk', 'Social Media'],
            ['Streamable', 'streamable.com', 'streamable', 'Video'],
            ['Mixcloud', 'mixcloud.com', 'mixcloud', 'Music & Audio'],
            ['Bandcamp', 'bandcamp.com', 'bandcamp', 'Music & Audio'],
            ['Flickr', 'flickr.com', 'flickr', 'Social Media'],
            ['Internet Archive', 'archive.org', 'archive.org', 'Education'],
            ['TED', 'ted.com', 'ted', 'Education'],
            ['PeerTube', 'peertube.social', 'peertube', 'Video'],
            ['Odysee', 'odysee.com', 'odysee', 'Video'],
            ['Niconico', 'nicovideo.jp', 'niconico', 'Video'],
            ['Likee', 'likee.video', 'likee', 'Social Media'],
            ['Bluesky', 'bsky.app', 'bluesky', 'Social Media'],
            ['LinkedIn', 'linkedin.com', 'linkedin', 'Social Media'],
            ['Loom', 'loom.com', 'loom', 'Video'],
            ['Wistia', 'wistia.com', 'wistia', 'Video'],
            ['Brightcove', 'brightcove.com', 'brightcove', 'Video'],
            ['Kuaishou', 'kuaishou.com', 'kuaishou', 'Social Media'],
            ['Douyin', 'douyin.com', 'douyin', 'Social Media'],
            ['Weibo', 'weibo.com', 'weibo', 'Social Media'],
            ['Rutube', 'rutube.ru', 'rutube', 'Video'],
            ['Kick', 'kick.com', 'kick', 'Streaming'],
        ];

        foreach ($catalog as $index => [$name, $domain, $extractor, $category]) {
            if (in_array($domain, $existing, true)) {
                continue;
            }

            DB::table('supported_sites')->insert([
                'name' => $name,
                'domain' => $domain,
                'icon' => strtoupper(substr($name, 0, 1)),
                'tone' => strtolower(str_replace([' ', '(', ')'], '-', $name)),
                'category' => $category,
                'backend_key' => $domain,
                'extractor_key' => $extractor,
                'is_enabled' => false,
                'is_verified' => false,
                'public_visible' => false,
                'is_featured' => false,
                'sort_order' => 100 + $index,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('supported_sites', function (Blueprint $table): void {
            foreach (['extractor_key', 'domain_aliases', 'is_verified', 'public_visible', 'is_featured', 'description', 'archived_at', 'verified_at'] as $column) {
                if (Schema::hasColumn('supported_sites', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
