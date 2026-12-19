<?php

return [
    'analysis' => [
        'binary' => env('VIDDOWNLOADER_ANALYZER_BINARY', ''),
        'timeout' => (int) env('VIDDOWNLOADER_ANALYZER_TIMEOUT', 25),
        'playlist_timeout' => (int) env('VIDDOWNLOADER_PLAYLIST_ANALYZER_TIMEOUT', 180),
    ],
    'media' => [
        'ffprobe_binary' => env('VIDDOWNLOADER_FFPROBE_BINARY', 'ffprobe'),
        'ffprobe_timeout' => (int) env('VIDDOWNLOADER_FFPROBE_TIMEOUT', 30),
        'ffmpeg_binary' => env('VIDDOWNLOADER_FFMPEG_BINARY', 'ffmpeg'),
        'ffmpeg_timeout' => (int) env('VIDDOWNLOADER_FFMPEG_TIMEOUT', 900),
        'download_timeout' => (int) env('VIDDOWNLOADER_DOWNLOAD_TIMEOUT', 3600),
        'download_retries' => (int) env('VIDDOWNLOADER_DOWNLOAD_RETRIES', 3),
        'fragment_retries' => (int) env('VIDDOWNLOADER_FRAGMENT_RETRIES', 10),
    ],
    'payments' => [
        // Keep false until a real provider checkout and signed webhook handler are configured.
        'configured' => (bool) env('VIDDOWNLOADER_PAYMENTS_CONFIGURED', false),
    ],
    'plans' => [
        ['name' => 'Free', 'description' => 'For casual users', 'price' => '0', 'monthly_price' => '0', 'annual_price' => '0', 'period' => 'forever', 'featured' => false, 'features' => ['5 downloads per day', 'Standard quality up to 720p', 'With advertisements']],
        ['name' => 'Pro', 'description' => 'For individuals', 'price' => env('VIDDOWNLOADER_PRO_MONTHLY_PRICE', '4.99'), 'monthly_price' => env('VIDDOWNLOADER_PRO_MONTHLY_PRICE', '4.99'), 'annual_price' => env('VIDDOWNLOADER_PRO_ANNUAL_PRICE', '49.90'), 'period' => 'month', 'featured' => true, 'features' => ['Unlimited downloads', 'High quality up to 4K', 'Ad-free experience', 'Priority processing']],
        ['name' => 'Business', 'description' => 'For teams & power users', 'price' => env('VIDDOWNLOADER_BUSINESS_MONTHLY_PRICE', '14.99'), 'monthly_price' => env('VIDDOWNLOADER_BUSINESS_MONTHLY_PRICE', '14.99'), 'annual_price' => env('VIDDOWNLOADER_BUSINESS_ANNUAL_PRICE', '149.90'), 'period' => 'month', 'featured' => false, 'features' => ['Everything in Pro', 'Bulk downloads', 'Higher speed & priority', 'Team access up to 5 users']],
    ],
    'supported_sites' => [
        ['name' => 'YouTube', 'domain' => 'youtube.com', 'icon' => '▶', 'tone' => 'youtube'], ['name' => 'Instagram', 'domain' => 'instagram.com', 'icon' => '◎', 'tone' => 'instagram'], ['name' => 'TikTok', 'domain' => 'tiktok.com', 'icon' => '♪', 'tone' => 'tiktok'], ['name' => 'Facebook', 'domain' => 'facebook.com', 'icon' => 'f', 'tone' => 'facebook'], ['name' => 'X (Twitter)', 'domain' => 'x.com', 'icon' => '𝕏', 'tone' => 'x'], ['name' => 'Vimeo', 'domain' => 'vimeo.com', 'icon' => 'V', 'tone' => 'vimeo'], ['name' => 'Dailymotion', 'domain' => 'dailymotion.com', 'icon' => 'd', 'tone' => 'daily'],
    ],
    'faqs' => [
        ['question' => 'Is VidDownloader free to use?', 'answer' => 'Yes. The Free plan gives you a daily allowance with standard quality. Paid plans add higher quality, more capacity and an ad-free experience.'], ['question' => 'Which websites are supported?', 'answer' => 'We support the platforms listed on our Supported Sites page. Availability is checked when you paste a URL, so we never pretend an unsupported source will work.'], ['question' => 'Can I download protected or private videos?', 'answer' => 'No. VidDownloader is for content you own or are authorized to use. We do not bypass DRM, paywalls, authentication or platform access controls.'], ['question' => 'What format should I choose?', 'answer' => 'MP4 is the best all-round video format. MP3 is useful when you only need the audio and have the right to use the source content.'],
    ],
];
