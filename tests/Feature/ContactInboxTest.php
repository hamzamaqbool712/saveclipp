<?php

namespace Tests\Feature;

use App\Jobs\SendTemplatedEmail;
use App\Models\ContactMessage;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ContactInboxTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_contact_submission_requires_an_email_otp_before_persistence(): void
    {
        $this->enableMail();
        Queue::fake();

        $response = $this->postJson(route('contact.submit'), ['name' => 'Ava Stone', 'email' => 'ava@example.com', 'subject' => 'Download help', 'message' => 'Please help with a supported download.']);

        $response->assertOk()->assertJsonPath('verification_required', true);
        $this->assertDatabaseCount('contact_messages', 0);
        $this->assertDatabaseCount('contact_otps', 1);
        $code = null;
        Queue::assertPushed(SendTemplatedEmail::class, function (SendTemplatedEmail $job) use (&$code): bool {
            $code = $job->variables['otp_code'] ?? null;

            return $job->templateKey === 'contact_email_verification';
        });

        $verified = $this->postJson(route('contact.verify'), ['token' => $response->json('token'), 'code' => $code]);

        $verified->assertOk()->assertJsonStructure(['reference']);
        $this->assertDatabaseHas('contact_messages', ['email' => 'ava@example.com']);
        $this->assertNotNull(ContactMessage::query()->firstOrFail()->email_verified_at);
    }

    public function test_disposable_domains_are_rejected_before_an_otp_is_sent(): void
    {
        $this->enableMail();
        Queue::fake();

        $response = $this->postJson(route('contact.submit'), ['name' => 'Spam User', 'email' => 'person@mailinator.com', 'subject' => 'Hello', 'message' => 'Please help.']);

        $response->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('contact_otps', 0);
        Queue::assertNothingPushed();
    }

    public function test_contact_inbox_requires_permission_and_shows_real_message_counts(): void
    {
        ContactMessage::create(['name' => 'Ava Stone', 'email' => 'ava@example.com', 'subject' => 'Question', 'message' => 'A real message', 'reference' => 'VD-261217-ABC123', 'email_verified_at' => now()]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => 'support_agent']);

        $response = $this->actingAs($staff, 'admin')->get(route('admin.contact-inbox.index'));

        $response->assertOk()->assertSee('Contact Inbox')->assertSee('VD-261217-ABC123')->assertSee('1');
    }

    public function test_reply_is_sanitized_logged_and_queued(): void
    {
        $this->enableMail();
        Queue::fake();
        $message = ContactMessage::create(['name' => 'Ava Stone', 'email' => 'ava@example.com', 'subject' => 'Question', 'message' => 'A real message', 'reference' => 'VD-261217-ABC123', 'email_verified_at' => now()]);
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->post(route('admin.contact-inbox.reply', $message), ['subject' => 'Re: Question', 'body_html' => '<p>Thanks</p><script>alert(1)</script>']);

        $response->assertRedirect();
        $this->assertDatabaseHas('contact_replies', ['contact_message_id' => $message->id, 'status' => 'queued']);
        $this->assertDatabaseMissing('contact_replies', ['body_html' => '<p>Thanks</p><script>alert(1)</script>']);
        Queue::assertPushed(SendTemplatedEmail::class);
    }

    public function test_contact_detail_renders_reply_composer_fields(): void
    {
        $message = ContactMessage::create(['name' => 'Ava Stone', 'email' => 'ava@example.com', 'subject' => 'Question', 'message' => 'A real message', 'reference' => 'VD-261217-ABC123', 'email_verified_at' => now()]);
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $this->actingAs($admin, 'admin')->get(route('admin.contact-inbox.show', $message))
            ->assertOk()
            ->assertSee('Reply to this message')
            ->assertSee('name="subject"', false)
            ->assertSee('name="body_html"', false)
            ->assertSee('Send and resolve')
            ->assertSee('Send reply');
    }

    private function enableMail(): void
    {
        foreach (['email_enabled' => '1', 'email_smtp_host' => 'smtp.example.com', 'email_smtp_port' => '587', 'email_smtp_encryption' => 'tls', 'email_from_name' => 'VidDownloader', 'email_from_address' => 'support@example.com'] as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        SiteSetting::updateOrCreate(['key' => 'email_smtp_password'], ['value' => Crypt::encryptString('password'), 'type' => 'encrypted']);
        SiteSetting::updateOrCreate(['key' => 'contact_validate_email_domain'], ['value' => '0', 'type' => 'boolean']);
        Cache::forget('email.settings');
    }
}
