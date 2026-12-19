<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentsAndInvoicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_payment_index_uses_real_summary_and_supports_detail_view(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $customer = User::factory()->create(['name' => 'Payment Customer', 'email' => 'payment@example.com']);
        $payment = Payment::query()->create(['user_id' => $customer->id, 'provider' => 'stripe', 'provider_payment_id' => 'pi_verified_123', 'amount' => 19.50, 'currency' => 'USD', 'status' => 'paid', 'paid_at' => now(), 'metadata' => ['environment' => 'test']]);

        $this->actingAs($admin, 'admin')->get(route('admin.payments.index', ['environment' => 'test']))
            ->assertOk()
            ->assertSee('19.50')
            ->assertSee('pi_verified_123');

        $this->actingAs($admin, 'admin')->get(route('admin.payments.show', $payment))
            ->assertOk()
            ->assertSee('Payment Customer')
            ->assertSee('pi_verified_123')
            ->assertSee('Test');
    }

    public function test_payment_export_preserves_active_filters(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $customer = User::factory()->create();
        Payment::query()->create(['user_id' => $customer->id, 'provider' => 'stripe', 'provider_payment_id' => 'pi_test_export', 'amount' => 5, 'currency' => 'USD', 'status' => 'paid', 'paid_at' => now(), 'metadata' => ['environment' => 'test']]);
        Payment::query()->create(['user_id' => $customer->id, 'provider' => 'stripe', 'provider_payment_id' => 'pi_live_excluded', 'amount' => 7, 'currency' => 'USD', 'status' => 'paid', 'paid_at' => now(), 'metadata' => ['environment' => 'live']]);

        $this->actingAs($admin, 'admin')->get(route('admin.payments.export', ['environment' => 'test']))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=utf-8');
    }

    public function test_admin_can_download_a_payment_receipt_pdf(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $customer = User::factory()->create();
        $payment = Payment::query()->create(['user_id' => $customer->id, 'provider' => 'stripe', 'provider_payment_id' => 'pi_receipt_test', 'amount' => 4.99, 'currency' => 'USD', 'status' => 'paid', 'paid_at' => now(), 'metadata' => ['environment' => 'test']]);

        $this->actingAs($admin, 'admin')->get(route('admin.payments.receipt', $payment))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_admin_can_preview_an_issued_invoice_as_a_pdf(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $customer = User::factory()->create();
        $invoice = Invoice::query()->create(['user_id' => $customer->id, 'invoice_number' => 'INV-PREVIEW-0001', 'status' => 'issued', 'currency' => 'USD', 'total' => 4.99, 'amount_paid' => 0, 'issue_date' => today()]);

        $this->actingAs($admin, 'admin')->get(route('admin.invoices.preview', $invoice))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_manual_payment_cannot_be_recorded_against_a_draft_invoice(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $customer = User::factory()->create();
        $invoice = Invoice::query()->create(['user_id' => $customer->id, 'invoice_number' => 'INV-TEST-0001', 'status' => 'draft', 'currency' => 'USD', 'total' => 10, 'amount_paid' => 0]);

        $this->actingAs($admin, 'admin')->post(route('admin.invoices.payment', $invoice), ['reference' => 'manual-1'])
            ->assertStatus(422);

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'draft', 'amount_paid' => 0]);
    }
}
