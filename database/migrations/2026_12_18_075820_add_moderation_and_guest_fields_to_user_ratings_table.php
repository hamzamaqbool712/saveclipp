<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_ratings')) {
            return;
        }

        Schema::table('user_ratings', function (Blueprint $table): void {
            if (! Schema::hasColumn('user_ratings', 'submission_key')) {
                $table->string('submission_key', 64)->nullable()->after('comment');
            }
            if (! Schema::hasColumn('user_ratings', 'ip_hash')) {
                $table->string('ip_hash', 64)->nullable()->after('submission_key');
            }
            if (! Schema::hasColumn('user_ratings', 'moderation_status')) {
                $table->string('moderation_status', 20)->default('approved')->after('is_published');
            }
            if (! Schema::hasColumn('user_ratings', 'moderated_at')) {
                $table->timestamp('moderated_at')->nullable()->after('moderation_status');
            }
            if (! Schema::hasColumn('user_ratings', 'moderated_by')) {
                $table->unsignedBigInteger('moderated_by')->nullable()->after('moderated_at');
            }
        });

        Schema::table('user_ratings', function (Blueprint $table): void {
            $table->index(['submission_key', 'created_at']);
            $table->index(['moderation_status', 'created_at']);
            $table->index(['ip_hash', 'created_at']);
        });

        $now = now();
        foreach ([
            ['ratings_enabled', '1', 'boolean'], ['ratings_homepage_link_visible', '1', 'boolean'],
            ['ratings_auto_popup_enabled', '0', 'boolean'], ['ratings_guest_enabled', '1', 'boolean'],
            ['ratings_popup_delay_ms', '0', 'integer'], ['ratings_cooldown_hours', '720', 'integer'],
            ['ratings_feedback_enabled', '1', 'boolean'], ['ratings_feedback_required', '0', 'boolean'],
            ['ratings_popup_heading', 'How was your experience?', 'string'],
            ['ratings_popup_description', "We'd love to hear your feedback!", 'string'],
            ['ratings_submit_label', 'Submit Rating', 'string'], ['ratings_not_now_label', 'Not now', 'string'],
            ['ratings_thank_you_heading', 'Thank you for your feedback!', 'string'],
            ['ratings_thank_you_description', 'Your feedback helps us improve SaveClipp.', 'string'],
            ['ratings_star_color', '#8b5cf6', 'string'], ['ratings_animation_duration', '400', 'integer'],
        ] as [$key, $value, $type]) {
            DB::table('site_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'type' => $type, 'is_public' => true, 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_ratings')) {
            return;
        }

        Schema::table('user_ratings', function (Blueprint $table): void {
            $table->dropIndex(['submission_key', 'created_at']);
            $table->dropIndex(['moderation_status', 'created_at']);
            $table->dropIndex(['ip_hash', 'created_at']);
            $table->dropColumn(['submission_key', 'ip_hash', 'moderation_status', 'moderated_at', 'moderated_by']);
        });
    }
};
