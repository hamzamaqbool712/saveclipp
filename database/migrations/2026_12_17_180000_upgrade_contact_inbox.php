<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->string('reference', 24)->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable()->index();
            $table->string('fingerprint', 64)->nullable()->index();
            $table->string('ip_address', 45)->nullable()->index();
            $table->text('user_agent')->nullable();
            $table->json('security_flags')->nullable();
            $table->unsignedSmallInteger('spam_score')->default(0);
            $table->string('priority', 20)->default('normal')->index();
            $table->boolean('is_starred')->default(false)->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('trashed_at')->nullable();
            $table->timestamp('spam_at')->nullable();
            $table->string('thread_message_id')->nullable()->index();
            $table->text('thread_references')->nullable();
        });

        Schema::create('contact_otps', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->index();
            $table->string('session_id')->index();
            $table->string('code_hash');
            $table->text('payload');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamps();
            $table->index(['email', 'session_id', 'verified_at']);
        });

        Schema::create('contact_replies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 20)->default('outbound');
            $table->string('status', 30)->default('draft')->index();
            $table->string('subject')->nullable();
            $table->longText('body_html')->nullable();
            $table->longText('body_text')->nullable();
            $table->string('message_id')->nullable()->index();
            $table->string('in_reply_to')->nullable();
            $table->text('references_header')->nullable();
            $table->foreignId('email_log_id')->nullable()->constrained('email_logs')->nullOnDelete();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['contact_message_id', 'created_at']);
        });

        Schema::create('contact_blocks', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 20);
            $table->string('value');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['type', 'value']);
        });

        $defaults = [
            'contact_require_email_verification' => ['1', 'boolean'],
            'contact_block_disposable_emails' => ['1', 'boolean'],
            'contact_validate_email_domain' => ['1', 'boolean'],
            'contact_spam_protection' => ['1', 'boolean'],
            'contact_captcha_provider' => ['none', 'string'],
            'contact_captcha_secret' => ['', 'encrypted'],
            'contact_otp_expiration' => ['10', 'integer'],
            'contact_otp_resend_cooldown' => ['60', 'integer'],
            'contact_otp_max_attempts' => ['5', 'integer'],
            'contact_max_submissions_ip' => ['5', 'integer'],
            'contact_max_submissions_email' => ['3', 'integer'],
            'contact_duplicate_detection' => ['1', 'boolean'],
            'contact_suspicious_url_filtering' => ['1', 'boolean'],
            'contact_spam_keyword_filtering' => ['1', 'boolean'],
            'contact_email_blacklist' => ['', 'string'],
            'contact_domain_blacklist' => ["mailinator.com\ntemp-mail.org\n10minutemail.com\nguerrillamail.com", 'string'],
            'contact_ip_blacklist' => ['', 'string'],
            'contact_email_allowlist' => ['', 'string'],
            'contact_spam_quarantine' => ['1', 'boolean'],
            'contact_max_subject_length' => ['180', 'integer'],
            'contact_max_message_length' => ['4000', 'integer'],
            'contact_data_retention_days' => ['365', 'integer'],
        ];
        foreach ($defaults as $key => [$value, $type]) {
            DB::table('site_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'type' => $type, 'is_public' => false, 'created_at' => now(), 'updated_at' => now()],
            );
        }

        $templates = [
            ['contact_email_verification', 'Contact email verification', 'Verify your VidDownloader contact request', 'Website · contact verification', ['user_name', 'user_email', 'otp_code', 'otp_expiry_minutes']],
            ['contact_submission_confirmation', 'Contact submission confirmation', 'We received your VidDownloader enquiry {{enquiry_reference}}', 'Website · contact received', ['user_name', 'enquiry_reference', 'subject', 'support_email']],
            ['admin_new_contact_enquiry', 'Admin new contact enquiry', 'New contact enquiry {{enquiry_reference}}', 'Website · admin enquiry', ['user_name', 'enquiry_reference', 'subject', 'message', 'user_email']],
            ['contact_support_reply', 'Customer support reply', 'Re: {{subject}}', 'Support · reply', ['user_name', 'enquiry_reference', 'subject', 'reply_html', 'support_email']],
            ['contact_enquiry_resolved', 'Contact enquiry resolved', 'Your VidDownloader enquiry {{enquiry_reference}} is resolved', 'Support · resolved', ['user_name', 'enquiry_reference', 'support_email']],
            ['contact_enquiry_reopened', 'Contact enquiry reopened', 'Your VidDownloader enquiry {{enquiry_reference}} is open again', 'Support · reopened', ['user_name', 'enquiry_reference', 'support_email']],
        ];
        foreach ($templates as [$key, $name, $subject, $event, $variables]) {
            $body = '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#111638"><h2>'.$name.'</h2><p>Hello {{user_name}},</p><p>Your enquiry reference is <strong>{{enquiry_reference}}</strong>.</p><p>{{reply_html}}</p><p>Need help? Contact {{support_email}}.</p></body></html>';
            DB::table('email_templates')->updateOrInsert(
                ['key' => $key],
                ['name' => $name, 'subject' => $subject, 'trigger_event' => $event, 'body_html' => $body, 'default_body_html' => $body, 'required_variables' => json_encode($variables, JSON_THROW_ON_ERROR), 'is_enabled' => true, 'is_system' => true, 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_blocks');
        Schema::dropIfExists('contact_replies');
        Schema::dropIfExists('contact_otps');
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->dropForeign(['assigned_to']);
            $table->dropColumn(['reference', 'email_verified_at', 'fingerprint', 'ip_address', 'user_agent', 'security_flags', 'spam_score', 'priority', 'is_starred', 'assigned_to', 'archived_at', 'trashed_at', 'spam_at', 'thread_message_id', 'thread_references']);
        });
        DB::table('site_settings')->where('key', 'like', 'contact_%')->delete();
        DB::table('email_templates')->whereIn('key', ['contact_email_verification', 'contact_submission_confirmation', 'admin_new_contact_enquiry', 'contact_support_reply', 'contact_enquiry_resolved', 'contact_enquiry_reopened'])->delete();
    }
};
