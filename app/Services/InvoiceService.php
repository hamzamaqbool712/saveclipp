<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function __construct(private InvoicePdfService $pdfs, private EmailTemplateService $emails) {}

    /** @param array<string, mixed> $attributes */
    public function createDraft(User $user, array $attributes): Invoice
    {
        return DB::transaction(function () use ($user, $attributes): Invoice {
            $items = $attributes['items'] ?? [];
            if ($items === []) {
                throw ValidationException::withMessages(['items' => 'Add at least one invoice line item.']);
            }
            $invoice = Invoice::create([
                'user_id' => $user->id,
                'subscription_id' => $attributes['subscription_id'] ?? null,
                'invoice_number' => $this->nextNumber(),
                'status' => 'draft',
                'currency' => strtoupper((string) ($attributes['currency'] ?? $this->setting('invoice_default_currency', 'USD'))),
                'issue_date' => $attributes['issue_date'] ?? null,
                'due_date' => $attributes['due_date'] ?? null,
                'billing_address' => $attributes['billing_address'] ?? null,
                'payment_instructions' => $attributes['payment_instructions'] ?? $this->setting('invoice_payment_instructions', ''),
                'notes' => $attributes['notes'] ?? null,
            ]);
            $this->replaceItems($invoice, $items, (float) ($attributes['tax_rate'] ?? $this->setting('invoice_default_tax_rate', '0')));

            return $invoice->fresh('items');
        });
    }

    /** @param array<int, array<string, mixed>> $items */
    public function replaceItems(Invoice $invoice, array $items, float $taxRate = 0): void
    {
        abort_unless($invoice->isMutable(), 422, 'Issued invoices cannot be edited.');
        $invoice->items()->delete();
        $subtotal = 0;
        $discount = 0;
        $tax = 0;
        foreach (array_values($items) as $index => $item) {
            $quantity = max(0.001, (float) ($item['quantity'] ?? 1));
            $unitPriceCents = max(0, (int) round((float) ($item['unit_price'] ?? 0) * 100));
            $grossCents = (int) round($quantity * $unitPriceCents);
            $discountCents = min($grossCents, max(0, (int) round((float) ($item['discount'] ?? 0) * 100)));
            $itemSubtotalCents = max(0, $grossCents - $discountCents);
            $itemTaxCents = (int) round($itemSubtotalCents * max(0, $taxRate) / 100);
            $itemTotalCents = $itemSubtotalCents + $itemTaxCents;
            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'description' => trim((string) ($item['description'] ?? 'Item')) ?: 'Item',
                'quantity' => $quantity,
                'unit_price' => $unitPriceCents / 100,
                'discount' => $discountCents / 100,
                'tax_rate' => $taxRate,
                'subtotal' => $itemSubtotalCents / 100,
                'tax' => $itemTaxCents / 100,
                'total' => $itemTotalCents / 100,
                'sort_order' => $index,
            ]);
            $subtotal += $grossCents;
            $discount += $discountCents;
            $tax += $itemTaxCents;
        }
        $invoice->update(['subtotal' => $subtotal / 100, 'discount' => $discount / 100, 'tax' => $tax / 100, 'tax_rate' => $taxRate, 'total' => ($subtotal - $discount + $tax) / 100]);
    }

    public function issue(Invoice $invoice, bool $send = false): Invoice
    {
        $invoice = DB::transaction(function () use ($invoice): Invoice {
            $invoice->refresh();
            abort_unless($invoice->isMutable(), 422, 'Only draft invoices can be issued.');
            $invoice->update(['status' => 'issued', 'issue_date' => $invoice->issue_date ?: today(), 'due_date' => $invoice->due_date ?: today()]);

            return $invoice->fresh(['user', 'items']);
        });
        $this->ensurePdf($invoice);
        if ($send) {
            $this->send($invoice);
        }

        return $invoice->fresh();
    }

    public function send(Invoice $invoice): void
    {
        abort_unless(in_array($invoice->status, ['issued', 'unpaid', 'overdue'], true), 422, 'Only issued invoices can be emailed.');
        $invoice->loadMissing('user');
        if (! $invoice->user?->email) {
            throw ValidationException::withMessages(['invoice' => 'The invoice customer has no email address.']);
        }
        $path = $this->ensurePdf($invoice);
        $log = $this->emails->queue('invoice_issued', $invoice->user->email, $this->variables($invoice), 'Billing · invoice issued', [$path]);
        if (! $log) {
            throw ValidationException::withMessages(['invoice' => 'Invoice email could not be queued because SMTP is disabled or incomplete.']);
        }
    }

    public function recordPayment(Invoice $invoice, ?Payment $payment = null, ?string $reference = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $payment, $reference): Invoice {
            $invoice->refresh();
            abort_unless(in_array($invoice->status, ['issued', 'unpaid', 'overdue'], true), 422, 'Only issued invoices can receive a payment.');
            abort_if($invoice->status === 'paid' || (float) $invoice->amount_paid >= (float) $invoice->total, 422, 'This invoice has already been paid.');
            $invoice->update(['status' => 'paid', 'amount_paid' => $invoice->total, 'paid_at' => now(), 'payment_id' => $payment?->id, 'metadata' => array_merge($invoice->metadata ?? [], ['payment_reference' => $reference])]);

            return $invoice->fresh();
        });
    }

    public function void(Invoice $invoice): Invoice
    {
        abort_unless($invoice->status !== 'paid', 422, 'Paid invoices cannot be voided.');
        $invoice->update(['status' => 'void', 'voided_at' => now()]);

        return $invoice->fresh();
    }

    public function ensurePdf(Invoice $invoice): string
    {
        if ($invoice->pdf_path && \Storage::disk('local')->exists($invoice->pdf_path)) {
            return \Storage::disk('local')->path($invoice->pdf_path);
        }

        return $this->pdfs->generate($invoice);
    }

    /** @return array<string, string> */
    public function variables(Invoice $invoice): array
    {
        $invoice->loadMissing('user');

        return [
            'user_name' => (string) ($invoice->user?->name ?: 'Customer'),
            'user_email' => (string) ($invoice->user?->email ?: ''),
            'invoice_number' => $invoice->invoice_number,
            'invoice_amount' => number_format((float) $invoice->total, 2),
            'currency' => strtoupper($invoice->currency),
            'due_date' => $invoice->due_date?->toFormattedDateString() ?: 'Due on receipt',
            'invoice_url' => route('account.invoices.show', $invoice),
            'company_name' => $this->setting('invoice_company_legal_name', config('app.name')),
            'support_email' => $this->setting('invoice_billing_email', config('mail.from.address')),
        ];
    }

    private function nextNumber(): string
    {
        $setting = SiteSetting::query()->where('key', 'invoice_next_number')->lockForUpdate()->first();
        if (! $setting) {
            $setting = SiteSetting::create(['key' => 'invoice_next_number', 'value' => '1001', 'type' => 'integer']);
        }
        $number = max(1, (int) $setting->value);
        $setting->update(['value' => (string) ($number + 1)]);

        return $this->setting('invoice_number_prefix', 'INV-').str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }

    private function setting(string $key, string $default): string
    {
        return (string) (SiteSetting::query()->where('key', $key)->value('value') ?: $default);
    }
}
