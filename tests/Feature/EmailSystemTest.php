<?php

namespace Tests\Feature;

use App\Jobs\SendTemplatedEmail;
use App\Models\EmailTemplate;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EmailSystemTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_can_open_email_system_with_seeded_templates(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->get(route('admin.settings.email', ['tab' => 'templates']));

        $response->assertOk()->assertSee('Email Templates')->assertSee('Email verification');
        $this->assertGreaterThanOrEqual(20, EmailTemplate::count());
    }

    public function test_smtp_password_is_encrypted_and_not_rendered(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->put(route('admin.settings.email.update'), [
            'email_smtp_provider' => 'Custom SMTP', 'email_smtp_host' => 'smtp.example.com', 'email_smtp_port' => 587,
            'email_smtp_encryption' => 'tls', 'email_smtp_username' => 'mailer@example.com', 'email_smtp_password' => 'secret-password',
            'email_from_name' => 'VidDownloader', 'email_from_address' => 'mailer@example.com', 'email_reply_to' => 'support@example.com', 'email_timeout' => 10,
        ]);

        $response->assertRedirect();
        $stored = SiteSetting::where('key', 'email_smtp_password')->value('value');
        $this->assertNotSame('secret-password', $stored);
        $this->assertSame('secret-password', Crypt::decryptString($stored));
        $this->actingAs($admin, 'admin')->get(route('admin.settings.email'))->assertDontSee('secret-password');
    }

    public function test_publishing_sanitizes_scripts_and_keeps_required_variables(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $template = EmailTemplate::where('key', 'email_verification')->firstOrFail();

        $this->actingAs($admin, 'admin')->put(route('admin.content.email-templates.update', $template), [
            'name' => $template->name, 'subject' => $template->subject, 'trigger_event' => $template->trigger_event,
            'body_html' => $template->body_html.'<script>alert(1)</script>', 'is_enabled' => '1', 'publish' => '1',
        ])->assertRedirect();

        $template->refresh();
        $this->assertStringNotContainsString('<script', $template->body_html);
        $this->assertNotNull($template->published_at);
    }

    public function test_custom_verification_dispatches_a_queued_email_when_smtp_is_ready(): void
    {
        $user = User::factory()->unverified()->create();
        foreach (['email_enabled' => '1', 'email_smtp_host' => 'smtp.example.com', 'email_smtp_port' => '587', 'email_smtp_encryption' => 'tls', 'email_from_name' => 'VidDownloader', 'email_from_address' => 'mailer@example.com'] as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        SiteSetting::updateOrCreate(['key' => 'email_smtp_password'], ['value' => Crypt::encryptString('password'), 'type' => 'encrypted']);
        Cache::forget('email.settings');
        Queue::fake();

        $user->sendEmailVerificationNotification();

        Queue::assertPushed(SendTemplatedEmail::class);
    }
}
