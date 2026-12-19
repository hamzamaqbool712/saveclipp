<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(ResolutionLibrarySeeder::class);
        $this->call(AdvancedMediaToolsSeeder::class);

        if (app()->environment('local')) {
            $this->call(DemoAdminSeeder::class);
            $this->call(DemoDataSeeder::class);
            $this->call(AdvertisementSeeder::class);
        }
    }
}
