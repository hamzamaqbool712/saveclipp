<?php

namespace Database\Seeders;

use App\Models\Advertisement;
use App\Models\SiteSetting;
use App\Services\AdvertisementService;
use Illuminate\Database\Seeder;

class AdvertisementSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $service = app(AdvertisementService::class);

        foreach ($service->dummyDefaults() as $default) {
            Advertisement::updateOrCreate(
                ['name' => $default['name']],
                array_merge($default, [
                    'provider' => 'dummy',
                    'position' => 'between',
                    'device_visibility' => 'all',
                    'desktop_enabled' => true,
                    'tablet_enabled' => true,
                    'mobile_enabled' => true,
                    'is_enabled' => true,
                    'code' => null,
                ]),
            );
        }

        SiteSetting::updateOrCreate(['key' => 'ads_mode'], ['value' => 'dummy', 'type' => 'string', 'is_public' => false]);
        SiteSetting::updateOrCreate(['key' => 'ads_enabled'], ['value' => '1', 'type' => 'boolean', 'is_public' => false]);
        SiteSetting::updateOrCreate(['key' => 'dummy_ads_enabled'], ['value' => '1', 'type' => 'boolean', 'is_public' => false]);
        SiteSetting::updateOrCreate(['key' => 'live_ads_enabled'], ['value' => '0', 'type' => 'boolean', 'is_public' => false]);
    }
}
