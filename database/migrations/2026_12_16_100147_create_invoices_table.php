<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('invoice_number')->unique();
            $table->string('stripe_invoice_id')->nullable()->unique();
            $table->string('provider')->nullable();
            $table->string('status', 30)->default('draft')->index();
            $table->char('currency', 3)->default('USD');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('tax_rate', 6, 3)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('pdf_path')->nullable();
            $table->text('payment_url')->nullable();
            $table->json('billing_address')->nullable();
            $table->text('payment_instructions')->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['issue_date', 'status']);
        });

        foreach ([
            'invoice_auto_generate' => ['1', 'boolean'],
            'invoice_auto_email' => ['1', 'boolean'],
            'invoice_number_prefix' => ['INV-', 'string'],
            'invoice_next_number' => ['1001', 'integer'],
            'invoice_company_legal_name' => ['', 'string'],
            'invoice_company_address' => ['', 'string'],
            'invoice_registration_number' => ['', 'string'],
            'invoice_tax_registration_number' => ['', 'string'],
            'invoice_billing_email' => ['', 'string'],
            'invoice_default_currency' => ['USD', 'string'],
            'invoice_default_tax_rate' => ['0', 'decimal'],
            'invoice_default_payment_terms' => ['Due on receipt', 'string'],
            'invoice_accent_color' => ['#5b45d8', 'string'],
            'invoice_footer_notes' => ['', 'string'],
            'invoice_payment_instructions' => ['', 'string'],
        ] as $key => [$value, $type]) {
            if (Schema::hasTable('site_settings') && DB::table('site_settings')->where('key', $key)->doesntExist()) {
                DB::table('site_settings')->insert(['key' => $key, 'value' => $value, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        if (Schema::hasTable('email_templates')) {
            foreach ([
                ['invoice_issued', 'Invoice issued', 'Invoice {{invoice_number}} from {{company_name}}', 'Billing · invoice issued', ['user_name', 'invoice_number', 'invoice_amount', 'currency', 'due_date', 'invoice_url', 'company_name']],
                ['payment_received', 'Payment received', 'Payment received for {{invoice_number}}', 'Billing · payment received', ['user_name', 'invoice_number', 'invoice_amount', 'currency', 'company_name']],
                ['invoice_reminder', 'Invoice reminder', 'Reminder: invoice {{invoice_number}} is due', 'Billing · invoice reminder', ['user_name', 'invoice_number', 'invoice_amount', 'currency', 'due_date', 'invoice_url']],
                ['invoice_overdue', 'Invoice overdue', 'Invoice {{invoice_number}} is overdue', 'Billing · invoice overdue', ['user_name', 'invoice_number', 'invoice_amount', 'currency', 'due_date', 'invoice_url']],
                ['account_banned', 'Account banned', 'Your account access has been restricted', 'Account · banned', ['user_name', 'support_email']],
                ['admin_user_message', 'Administrator message', 'Message from {{company_name}}', 'Admin · customer message', ['user_name', 'message', 'company_name', 'support_email']],
            ] as [$key, $name, $subject, $event, $variables]) {
                if (DB::table('email_templates')->where('key', $key)->doesntExist()) {
                    $body = '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#111638"><h1>'.e($name).'</h1><p>Hello {{user_name}},</p><p>{{message}}</p><p>This is an official message from {{company_name}}.</p><p>Invoice: {{invoice_number}}<br>Amount: {{invoice_amount}} {{currency}}<br>Due: {{due_date}}</p><p><a href="{{invoice_url}}">View invoice</a></p><p>{{support_email}}</p></body></html>';
                    DB::table('email_templates')->insert(['key' => $key, 'name' => $name, 'subject' => $subject, 'trigger_event' => $event, 'body_html' => $body, 'default_body_html' => $body, 'required_variables' => json_encode($variables, JSON_THROW_ON_ERROR), 'is_enabled' => true, 'is_system' => true, 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
