<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('email_templates')->where('key', 'contact_email_verification')->update([
            'body_html' => '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#111638"><h2>Verify your contact request</h2><p>Hello {{user_name}},</p><p>Enter this verification code to send your message:</p><p style="font-size:32px;letter-spacing:8px;font-weight:700">{{otp_code}}</p><p>This code expires in {{otp_expiry_minutes}} minutes.</p><p>If you did not request this, you can ignore this email.</p></body></html>',
            'default_body_html' => '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#111638"><h2>Verify your contact request</h2><p>Hello {{user_name}},</p><p>Enter this verification code to send your message:</p><p style="font-size:32px;letter-spacing:8px;font-weight:700">{{otp_code}}</p><p>This code expires in {{otp_expiry_minutes}} minutes.</p><p>If you did not request this, you can ignore this email.</p></body></html>',
            'required_variables' => json_encode(['user_name', 'user_email', 'otp_code', 'otp_expiry_minutes'], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);
        DB::table('email_templates')->where('key', 'contact_submission_confirmation')->update(['body_html' => '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#111638"><h2>We received your enquiry</h2><p>Hello {{user_name}},</p><p>Your reference is <strong>{{enquiry_reference}}</strong>.</p><p>Subject: {{subject}}</p><p>Our support team will review your message and reply to {{support_email}} if needed.</p></body></html>', 'default_body_html' => '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#111638"><h2>We received your enquiry</h2><p>Hello {{user_name}},</p><p>Your reference is <strong>{{enquiry_reference}}</strong>.</p><p>Subject: {{subject}}</p><p>Our support team will review your message and reply to {{support_email}} if needed.</p></body></html>', 'updated_at' => now()]);
        DB::table('email_templates')->where('key', 'admin_new_contact_enquiry')->update(['body_html' => '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#111638"><h2>New contact enquiry</h2><p>{{user_name}} ({{user_email}}) submitted <strong>{{enquiry_reference}}</strong>.</p><p>Subject: {{subject}}</p><p>{{message}}</p></body></html>', 'default_body_html' => '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#111638"><h2>New contact enquiry</h2><p>{{user_name}} ({{user_email}}) submitted <strong>{{enquiry_reference}}</strong>.</p><p>Subject: {{subject}}</p><p>{{message}}</p></body></html>', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // The previous template is still a valid fallback and is intentionally retained on rollback.
    }
};
