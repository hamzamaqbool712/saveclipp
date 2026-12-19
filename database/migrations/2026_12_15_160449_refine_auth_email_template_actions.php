<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ([
            'email_verification' => ['verification_url', 'Verify email address'],
            'password_reset' => ['password_reset_url', 'Reset password'],
            'download_completed' => ['download_url', 'Download file'],
        ] as $key => [$variable, $label]) {
            $template = DB::table('email_templates')->where('key', $key)->first();
            if (! $template) {
                continue;
            }

            $body = str_replace(['{{dashboard_url}}', 'Open VidDownloader'], ['{{'.$variable.'}}', $label], (string) $template->body_html);
            DB::table('email_templates')->where('key', $key)->update(['body_html' => $body, 'default_body_html' => $body, 'updated_at' => now()]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Default content is intentionally preserved during rollback.
    }
};
