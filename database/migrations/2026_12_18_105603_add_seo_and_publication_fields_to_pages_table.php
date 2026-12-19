<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pages')) {
            return;
        }

        Schema::table('pages', function (Blueprint $table): void {
            if (! Schema::hasColumn('pages', 'canonical_url')) {
                $table->string('canonical_url', 500)->nullable()->after('meta_description');
            }
            if (! Schema::hasColumn('pages', 'robots_index')) {
                $table->boolean('robots_index')->default(true)->after('canonical_url');
            }
            if (! Schema::hasColumn('pages', 'published_at')) {
                $table->timestamp('published_at')->nullable()->after('last_updated_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pages')) {
            return;
        }

        Schema::table('pages', function (Blueprint $table): void {
            $columns = array_values(array_filter(['canonical_url', 'robots_index', 'published_at'], fn (string $column): bool => Schema::hasColumn('pages', $column)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
