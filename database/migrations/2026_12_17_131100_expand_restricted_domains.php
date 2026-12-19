<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restricted_domains', function (Blueprint $table): void {
            if (! Schema::hasColumn('restricted_domains', 'category')) {
                $table->string('category')->nullable()->after('reason');
            }
            if (! Schema::hasColumn('restricted_domains', 'permanent')) {
                $table->boolean('permanent')->default(false)->after('include_subdomains');
            }
            if (! Schema::hasColumn('restricted_domains', 'expires_at')) {
                $table->timestamp('expires_at')->nullable()->after('permanent');
            }
            if (! Schema::hasColumn('restricted_domains', 'notes')) {
                $table->text('notes')->nullable()->after('expires_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('restricted_domains', function (Blueprint $table): void {
            foreach (['category', 'permanent', 'expires_at', 'notes'] as $column) {
                if (Schema::hasColumn('restricted_domains', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
