<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('download_performance_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('download_job_id')->nullable()->constrained('download_jobs')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type', 40);
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['event_type', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('download_performance_events');
    }
};
