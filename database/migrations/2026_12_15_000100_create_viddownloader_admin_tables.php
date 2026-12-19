<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('plans')) {
            if (! DB::table('plans')->exists()) {
                $this->seedReferenceData();
            }

            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('password');
            $table->string('admin_role')->default('support_agent')->after('is_admin');
            $table->string('status')->default('active')->index()->after('admin_role');
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->decimal('monthly_price', 10, 2)->default(0);
            $table->decimal('annual_price', 10, 2)->default(0);
            $table->unsignedInteger('download_limit')->nullable();
            $table->string('max_quality')->nullable();
            $table->json('formats')->nullable();
            $table->boolean('ad_free')->default(false);
            $table->boolean('priority_processing')->default(false);
            $table->boolean('bulk_downloads')->default(false);
            $table->boolean('team_access')->default(false);
            $table->unsignedSmallInteger('max_team_members')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('provider')->nullable();
            $table->string('provider_subscription_id')->nullable()->unique();
            $table->string('status')->index();
            $table->string('billing_cycle')->default('monthly');
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamps();
            $table->index(['status', 'current_period_end']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider');
            $table->string('provider_payment_id')->nullable()->unique();
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->string('status')->index();
            $table->timestamp('paid_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['status', 'paid_at']);
        });

        Schema::create('download_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('url');
            $table->string('source_platform')->nullable();
            $table->string('title')->nullable();
            $table->text('thumbnail_url')->nullable();
            $table->string('format', 20)->nullable();
            $table->string('quality', 30)->nullable();
            $table->string('format_id', 100)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('status')->default('pending')->index();
            $table->text('error_message')->nullable();
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('processing_duration_ms')->nullable();
            $table->string('file_path')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['source_platform', 'status', 'created_at']);
        });

        Schema::create('supported_sites', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('domain')->unique();
            $table->string('icon')->nullable();
            $table->string('tone')->nullable();
            $table->string('category')->default('video');
            $table->string('backend_key')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->string('compatibility_note')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value')->nullable();
            $table->string('type')->default('string');
            $table->boolean('is_public')->default(false);
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->longText('content')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description')->nullable();
            $table->string('status')->default('published')->index();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question');
            $table->text('answer');
            $table->string('category')->default('General');
            $table->string('status')->default('published')->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('blog_articles', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('category')->nullable();
            $table->text('excerpt')->nullable();
            $table->longText('body')->nullable();
            $table->json('tags')->nullable();
            $table->string('featured_image')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description')->nullable();
            $table->string('status')->default('draft')->index();
            $table->boolean('is_featured')->default(false);
            $table->timestamp('published_at')->nullable()->index();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('subject');
            $table->text('message');
            $table->string('status')->default('new')->index();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('status')->default('active')->index();
            $table->timestamp('subscribed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('advertisements', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('placement');
            $table->text('code')->nullable();
            $table->boolean('is_enabled')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->timestamps();
        });

        Schema::create('admin_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['target_type', 'target_id']);
        });

        Schema::create('admin_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('message')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at']);
        });

        $this->seedReferenceData();
    }

    private function seedReferenceData(): void
    {
        $now = now();
        DB::table('plans')->insert([
            ['name' => 'Free', 'slug' => 'free', 'description' => 'For casual users', 'monthly_price' => 0, 'annual_price' => 0, 'download_limit' => 5, 'max_quality' => '720p', 'formats' => json_encode(['mp4', 'mp3']), 'ad_free' => false, 'priority_processing' => false, 'bulk_downloads' => false, 'team_access' => false, 'max_team_members' => null, 'is_active' => true, 'is_featured' => false, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Pro', 'slug' => 'pro', 'description' => 'For individuals', 'monthly_price' => (float) env('VIDDOWNLOADER_PRO_MONTHLY_PRICE', 4.99), 'annual_price' => (float) env('VIDDOWNLOADER_PRO_ANNUAL_PRICE', 49.90), 'download_limit' => null, 'max_quality' => '4K', 'formats' => json_encode(['mp4', 'mp3']), 'ad_free' => true, 'priority_processing' => true, 'bulk_downloads' => false, 'team_access' => false, 'max_team_members' => null, 'is_active' => true, 'is_featured' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Business', 'slug' => 'business', 'description' => 'For teams and power users', 'monthly_price' => (float) env('VIDDOWNLOADER_BUSINESS_MONTHLY_PRICE', 14.99), 'annual_price' => (float) env('VIDDOWNLOADER_BUSINESS_ANNUAL_PRICE', 149.90), 'download_limit' => null, 'max_quality' => '4K', 'formats' => json_encode(['mp4', 'mp3']), 'ad_free' => true, 'priority_processing' => true, 'bulk_downloads' => true, 'team_access' => true, 'max_team_members' => 5, 'is_active' => true, 'is_featured' => false, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $sites = config('viddownloader.supported_sites', []);
        DB::table('supported_sites')->insert(array_map(fn (array $site, int $index) => ['name' => $site['name'], 'domain' => $site['domain'], 'icon' => $site['icon'], 'tone' => $site['tone'], 'backend_key' => $site['domain'], 'is_enabled' => true, 'sort_order' => $index + 1, 'created_at' => $now, 'updated_at' => $now], $sites, array_keys($sites)));
        DB::table('faqs')->insert(array_map(fn (array $faq, int $index) => ['question' => $faq['question'], 'answer' => $faq['answer'], 'category' => 'General', 'status' => 'published', 'sort_order' => $index + 1, 'created_at' => $now, 'updated_at' => $now], config('viddownloader.faqs', []), array_keys(config('viddownloader.faqs', []))));
        DB::table('blog_articles')->insert([
            ['slug' => 'quality-guide', 'category' => 'Product guide', 'title' => 'How to choose the right format and quality', 'excerpt' => 'A practical way to think about file type, resolution and where the finished video will be used.', 'body' => 'Start with the purpose of the file, not the largest number in the menu. MP4 is the practical choice for broad compatibility, while higher resolutions make the most sense when the original source and your final destination support them.', 'status' => 'published', 'published_at' => $now->copy()->subDays(5), 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'responsible-downloading', 'category' => 'Trust & safety', 'title' => 'A responsible approach to downloading video', 'excerpt' => 'Why clear source validation and respect for access controls belong in the product experience.', 'body' => 'VidDownloader is designed for content you own or are authorized to use. We validate sources, avoid access restrictions and keep the product clear about what it can and cannot process.', 'status' => 'published', 'published_at' => $now->copy()->subDays(11), 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_notifications');
        Schema::dropIfExists('admin_activity_logs');
        Schema::dropIfExists('advertisements');
        Schema::dropIfExists('newsletter_subscribers');
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('blog_articles');
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('supported_sites');
        Schema::dropIfExists('download_jobs');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_admin', 'admin_role', 'status']);
        });
    }
};
