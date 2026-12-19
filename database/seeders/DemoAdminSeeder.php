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

        $email = (string) env('SAVECLIPP_DEMO_ADMIN_EMAIL');
        $password = (string) env('SAVECLIPP_DEMO_ADMIN_PASSWORD');
        if ($email === '' || $password === '') {
            $this->command?->warn('Demo admin seeding skipped; set SAVECLIPP_DEMO_ADMIN_EMAIL and SAVECLIPP_DEMO_ADMIN_PASSWORD to enable it.');

            return;
        }

        $user = User::firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => (string) env('SAVECLIPP_DEMO_ADMIN_NAME', 'Demo Admin'),
            'email_verified_at' => now(),
            'is_admin' => true,
            'admin_role' => 'super_admin',
            'status' => 'active',
        ]);
        $user->password = Hash::make($password);
        $user->save();

        $this->command?->info("Demo admin ready: {$email}");
    }
}
