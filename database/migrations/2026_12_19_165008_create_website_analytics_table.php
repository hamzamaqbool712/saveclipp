<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_analytics', function (Blueprint $table) {
            $table->id();
            $table->dateTime('occurred_at')->index();
            $table->string('visitor_hash', 64)->index();
            $table->char('country_code', 2)->default('ZZ')->index();
            $table->string('path', 255);
            $table->string('user_agent', 500)->nullable();
            $table->index(['occurred_at', 'country_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_analytics');
    }
};
