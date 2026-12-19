<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('subject');
            $table->string('trigger_event')->nullable();
            $table->longText('body_html');
            $table->longText('default_body_html')->nullable();
            $table->json('required_variables')->nullable();
            $table->boolean('is_enabled')->default(true)->index();
            $table->boolean('is_system')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('email_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('recipient');
            $table->string('subject');
            $table->string('template_key')->nullable()->index();
            $table->string('trigger_event')->nullable()->index();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('status')->default('queued')->index();
            $table->text('failure_reason')->nullable();
            $table->unsignedSmallInteger('retry_count')->default(0);
            $table->string('provider_message_id')->nullable();
            $table->longText('payload')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['recipient', 'created_at']);
        });

        Schema::create('email_media', function (Blueprint $table): void {
            $table->id();
            $table->string('filename');
            $table->string('path');
            $table->text('url');
            $table->string('alt_text')->nullable();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $templates = [
            ['email_verification', 'Email verification', 'Verify your VidDownloader email', 'Authentication · verification', ['user_name', 'user_email', 'verification_url']],
            ['welcome', 'Welcome email', 'Welcome to VidDownloader', 'Authentication · welcome', ['user_name', 'dashboard_url']],
            ['password_reset', 'Password reset', 'Reset your VidDownloader password', 'Authentication · password reset', ['user_name', 'password_reset_url']],
            ['password_changed', 'Password changed', 'Your VidDownloader password was changed', 'Authentication · password changed', ['user_name', 'support_email']],
            ['subscription_activated', 'Subscription activated', 'Your {{plan_name}} plan is active', 'Subscription · activated', ['user_name', 'plan_name', 'subscription_price']],
            ['subscription_upgraded', 'Subscription upgraded', 'Your VidDownloader plan was upgraded', 'Subscription · upgraded', ['user_name', 'plan_name']],
            ['subscription_downgraded', 'Subscription downgraded', 'Your VidDownloader plan was updated', 'Subscription · downgraded', ['user_name', 'plan_name']],
            ['subscription_cancelled', 'Subscription cancelled', 'Your VidDownloader subscription was cancelled', 'Subscription · cancelled', ['user_name', 'plan_name', 'expiry_date']],
            ['subscription_renewed', 'Subscription renewed', 'Your VidDownloader subscription was renewed', 'Subscription · renewed', ['user_name', 'plan_name', 'renewal_date']],
            ['subscription_expiry_reminder', 'Subscription expiry reminder', 'Your VidDownloader subscription is ending soon', 'Subscription · expiry reminder', ['user_name', 'plan_name', 'expiry_date']],
            ['payment_successful', 'Payment successful', 'Payment received by VidDownloader', 'Payments · successful', ['user_name', 'payment_amount', 'transaction_id']],
            ['payment_failed', 'Payment failed', 'Action needed: your VidDownloader payment failed', 'Payments · failed', ['user_name', 'payment_amount', 'support_email']],
            ['payment_receipt', 'Payment receipt', 'Your VidDownloader payment receipt', 'Payments · receipt', ['user_name', 'payment_amount', 'transaction_id']],
            ['refund_confirmation', 'Refund confirmation', 'Your VidDownloader refund is confirmed', 'Payments · refund', ['user_name', 'payment_amount', 'transaction_id']],
            ['download_completed', 'Download completed', 'Your VidDownloader download is ready', 'Downloads · completed', ['user_name', 'download_url']],
            ['download_failed', 'Download failed', 'Your VidDownloader download needs attention', 'Downloads · failed', ['user_name', 'support_email']],
            ['account_suspended', 'Account suspended', 'Your VidDownloader account has been suspended', 'Account · suspended', ['user_name', 'support_email']],
            ['account_restored', 'Account restored', 'Your VidDownloader account has been restored', 'Account · restored', ['user_name', 'dashboard_url']],
            ['contact_confirmation', 'Contact form confirmation', 'We received your message', 'Website · contact form', ['user_name', 'support_email']],
            ['newsletter', 'Newsletter', 'The latest from VidDownloader', 'Marketing · newsletter', ['user_name', 'unsubscribe_url']],
        ];

        foreach ($templates as [$key, $name, $subject, $event, $variables]) {
            $body = $this->templateHtml($name, $variables);
            DB::table('email_templates')->insert([
                'key' => $key,
                'name' => $name,
                'subject' => $subject,
                'trigger_event' => $event,
                'body_html' => $body,
                'default_body_html' => $body,
                'required_variables' => json_encode($variables, JSON_THROW_ON_ERROR),
                'is_enabled' => true,
                'is_system' => true,
                'published_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function templateHtml(string $name, array $variables): string
    {
        $variableHint = implode(', ', array_map(static fn (string $variable): string => '{{'.$variable.'}}', $variables));

        return '<!doctype html><html><body style="margin:0;background:#f1f4ff;font-family:Arial,sans-serif;color:#111638"><div style="max-width:600px;margin:0 auto;padding:32px 18px"><div style="background:linear-gradient(135deg,#111b4d,#6737e8);padding:26px;border-radius:18px 18px 0 0;color:#fff"><strong style="font-size:22px">VidDownloader</strong></div><div style="background:#fff;padding:36px;border-radius:0 0 18px 18px"><p style="margin-top:0;color:#69769b;font-size:13px">'.$name.'</p><h1 style="font-size:26px;margin:0 0 18px">Hello {{user_name}},</h1><p style="font-size:16px;line-height:1.7;color:#4d5b84">This is a fully editable VidDownloader email template. Replace this copy in the Email Templates editor and use the approved variables below.</p><p style="font-size:13px;color:#7a86a7">Available variables: '.$variableHint.'</p><a href="{{dashboard_url}}" style="display:inline-block;background:#7137ed;color:#fff;text-decoration:none;padding:13px 22px;border-radius:10px;font-weight:700">Open VidDownloader</a><hr style="border:0;border-top:1px solid #e7ebf5;margin:28px 0"><p style="font-size:12px;color:#8994b2;margin-bottom:0">Need help? Contact {{support_email}}.</p></div></div></body></html>';
    }

    public function down(): void
    {
        Schema::dropIfExists('email_media');
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('email_templates');
    }
};
