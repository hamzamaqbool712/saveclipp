<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('site_settings')->updateOrInsert(['key' => 'contact_captcha_site_key'], ['value' => '', 'type' => 'string', 'is_public' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('site_settings')->where('key', 'contact_captcha_site_key')->delete();
    }
};
