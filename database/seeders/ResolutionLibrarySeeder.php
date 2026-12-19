<?php

namespace Database\Seeders;

use App\Models\DownloadFeature;
use App\Services\ResolutionLabelService;
use Illuminate\Database\Seeder;

class ResolutionLibrarySeeder extends Seeder
{
    public function run(): void
    {
        $labels = app(ResolutionLabelService::class);

        foreach ([144, 240, 360, 480, 540, 720, 1080, 1440, 2160, 2880, 3240, 3780, 4320, 4860, 5400, 6480, 7560, 8640, 9720, 10800, 12960, 17280] as $order => $height) {
            $dimensions = $labels->defaultDimensions($height);
            $badge = $labels->badgeForHeight($height);
            $identifier = $labels->identifierFor($height, $dimensions['width']);
            $isFree = $height <= 1080;

            DownloadFeature::query()->firstOrCreate(
                ['key' => 'resolution.'.$identifier],
                [
                    'name' => $height.'p'.($badge ? ' '.$badge : '').' video',
                    'description' => 'Native '.$height.'p source resolution.',
                    'kind' => 'resolution',
                    'target_value' => $identifier,
                    'resolution_identifier' => $identifier,
                    'pixel_width' => $dimensions['width'],
                    'pixel_height' => $height,
                    'processing_mode' => 'native_only',
                    'is_enabled' => true,
                    'access_mode' => $isFree ? 'everyone' : 'premium',
                    'display_label' => null,
                    'quality_badge' => $badge,
                    'badge_color' => $height >= 1440 ? '#8b5cf6' : '#64748b',
                    'display_order' => 100 + ($order * 10),
                    'upgrade_message' => 'Upgrade your plan to unlock this resolution.',
                    'show_lock_icon' => true,
                    'show_premium_icon' => ! $isFree,
                    'is_discovered' => false,
                ],
            );
        }
    }
}
