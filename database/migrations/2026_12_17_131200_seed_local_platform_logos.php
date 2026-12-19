<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $logos = [
            'youtube.com' => '/images/platforms/youtube.svg',
            'instagram.com' => '/images/platforms/instagram.svg',
            'tiktok.com' => '/images/platforms/tiktok.svg',
            'facebook.com' => '/images/platforms/facebook.svg',
            'x.com' => '/images/platforms/x.svg',
            'vimeo.com' => '/images/platforms/vimeo.svg',
            'dailymotion.com' => '/images/platforms/dailymotion.svg',
        ];

        foreach ($logos as $domain => $logoPath) {
            DB::table('supported_sites')
                ->where('domain', $domain)
                ->whereNull('logo_path')
                ->update(['logo_path' => $logoPath]);
        }
    }

    public function down(): void
    {
        DB::table('supported_sites')
            ->whereIn('domain', [
                'youtube.com',
                'instagram.com',
                'tiktok.com',
                'facebook.com',
                'x.com',
                'vimeo.com',
                'dailymotion.com',
            ])
            ->whereIn('logo_path', [
                '/images/platforms/youtube.svg',
                '/images/platforms/instagram.svg',
                '/images/platforms/tiktok.svg',
                '/images/platforms/facebook.svg',
                '/images/platforms/x.svg',
                '/images/platforms/vimeo.svg',
                '/images/platforms/dailymotion.svg',
            ])
            ->update(['logo_path' => null]);
    }
};
