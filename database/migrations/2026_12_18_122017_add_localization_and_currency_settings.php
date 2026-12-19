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
        foreach (['currency_default' => 'USD', 'currency_enabled' => 'USD,EUR,GBP,AED,PKR,INR,CAD,AUD,JPY,CNY', 'currency_rates' => '{}', 'locale_default' => 'en', 'locale_enabled' => 'en,es,fr,de,ar,pt,id,hi,ur,tr,ja,ko,zh-CN,it,ru'] as $key => $value) {
            DB::table('site_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'type' => 'string', 'is_public' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('site_settings')->whereIn('key', ['currency_default', 'currency_enabled', 'currency_rates', 'locale_default', 'locale_enabled'])->delete();
    }
};
