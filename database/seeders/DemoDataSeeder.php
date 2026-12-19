<?php

namespace Database\Seeders;

use App\Models\AdminNotification;
use App\Models\DownloadJob;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $email = (string) env('SAVECLIPP_DEMO_USER_EMAIL');
        $password = (string) env('SAVECLIPP_DEMO_USER_PASSWORD');
        if ($email === '' || $password === '') {
            $this->command?->warn('Demo data seeding skipped; set SAVECLIPP_DEMO_USER_EMAIL and SAVECLIPP_DEMO_USER_PASSWORD to enable it.');

            return;
        }

        $free = Plan::where('slug', 'free')->first();
        if (! $free) {
            $free = Plan::create(['name' => 'Free', 'slug' => 'free', 'description' => 'For casual users', 'download_limit' => 5, 'max_quality' => '720p', 'formats' => ['mp4', 'mp3'], 'is_active' => true, 'sort_order' => 1]);
        }
        $user = User::firstOrCreate(['email' => $email], ['name' => (string) env('SAVECLIPP_DEMO_USER_NAME', 'Demo User'), 'password' => Hash::make($password), 'email_verified_at' => now(), 'status' => 'active']);
        $subscription = Subscription::firstOrCreate(['user_id' => $user->id, 'plan_id' => $free->id], ['provider' => 'demo', 'status' => 'active', 'billing_cycle' => 'monthly', 'current_period_start' => now(), 'current_period_end' => now()->addYear()]);
        DownloadJob::firstOrCreate(['user_id' => $user->id, 'url' => 'https://www.youtube.com/watch?v=demo-video'], ['source_platform' => 'YouTube', 'title' => 'Demo video record', 'format' => 'mp4', 'quality' => '720p', 'status' => 'completed', 'completed_at' => now(), 'metadata' => ['fixture' => true]]);
        Payment::firstOrCreate(['provider_payment_id' => 'demo-payment-001'], ['user_id' => $user->id, 'subscription_id' => $subscription->id, 'provider' => 'demo', 'amount' => 0, 'currency' => 'USD', 'status' => 'paid', 'paid_at' => now(), 'metadata' => ['fixture' => true]]);
        $admin = User::where('email', (string) env('SAVECLIPP_DEMO_ADMIN_EMAIL'))->first();
        if ($admin) {
            AdminNotification::firstOrCreate(['user_id' => $admin->id, 'title' => 'Demo data is ready'], ['type' => 'system', 'message' => 'Use the local demo account to exercise the admin and customer flows.']);
        }
        $this->command?->info("Local demo user ready: {$email}");
    }
}
