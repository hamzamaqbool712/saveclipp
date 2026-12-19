<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoAdminSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('Demo admin seeding is disabled outside the local environment.');

            return;
        }

        $fixturePath = database_path('seeders/fixtures/demo-admin.json');
        $fixture = json_decode((string) file_get_contents($fixturePath), true, 512, JSON_THROW_ON_ERROR);

        $user = User::firstOrNew(['email' => $fixture['email']]);
        $user->forceFill([
            'name' => $fixture['name'],
            'email_verified_at' => now(),
            'is_admin' => true,
            'admin_role' => $fixture['admin_role'],
            'status' => $fixture['status'],
        ]);
        $user->password = Hash::make($fixture['password']);
        $user->save();

        $this->command?->info("Demo admin ready: {$fixture['email']}");
    }
}
