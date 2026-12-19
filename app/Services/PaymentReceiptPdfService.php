<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Storage;

class PaymentReceiptPdfService
{
    public function generate(Payment $payment): string
    {
        $payment->loadMissing(['user', 'subscription.plan', 'invoices']);
        $settings = SiteSetting::query()->whereIn('key', [
            'website_name', 'invoice_company_legal_name', 'invoice_company_address', 'invoice_registration_number',
            'invoice_tax_registration_number', 'invoice_billing_email', 'invoice_footer_notes',
        ])->pluck('value', 'key');
        $environment = $this->environment($payment);
        $company = trim((string) ($settings->get('invoice_company_legal_name') ?: $settings->get('website_name') ?: config('app.name', 'SaveClipp')));
        $date = $payment->paid_at?->format('M j, Y · g:i A') ?: $payment->created_at?->format('M j, Y · g:i A') ?: '—';
        $invoice = $payment->invoices->first();
        $lines = [
            strtoupper($company),
            (string) ($settings->get('invoice_company_address') ?: 'Payment services'),
            $settings->get('invoice_billing_email') ? 'Billing: '.$settings->get('invoice_billing_email') : '',
            '',
            'PAYMENT RECEIPT',
            'Receipt number: RCPT-'.str_pad((string) $payment->id, 8, '0', STR_PAD_LEFT),
            'Status: '.strtoupper((string) $payment->status),
            'Environment: '.ucfirst($environment).' mode',
            '',
            'Customer',
            $payment->user?->name ?: 'Guest customer',
            $payment->user?->email ?: '—',
            '',
            'Payment details',
            'Amount: '.strtoupper((string) ($payment->currency ?: 'USD')).' '.number_format((float) $payment->amount, 2),
            'Payment date: '.$date,
            'Provider: '.ucfirst((string) ($payment->provider ?: '—')),
            'Transaction reference: '.($payment->provider_payment_id ?: '—'),
            'Subscription: '.($payment->subscription?->plan?->name ?: '—'),
            'Billing cycle: '.ucfirst((string) ($payment->subscription?->billing_cycle ?: '—')),
            'Linked invoice: '.($invoice?->invoice_number ?: '—'),
            '',
            (string) ($settings->get('invoice_registration_number') ? 'Registration no.: '.$settings->get('invoice_registration_number') : ''),
            (string) ($settings->get('invoice_tax_registration_number') ? 'Tax no.: '.$settings->get('invoice_tax_registration_number') : ''),
            (string) ($settings->get('invoice_footer_notes') ?: 'Thank you for choosing '.$company.'.'),
        ];

        if ($environment === 'test') {
            array_splice($lines, 4, 0, ['TEST MODE']);
        }

        $path = 'receipts/receipt-'.str($payment->provider_payment_id ?: (string) $payment->id)->slug('_').'.pdf';
        Storage::disk('local')->put($path, $this->pdf($lines, $company));

        return Storage::disk('local')->path($path);
    }

    /** @param array<int, string> $lines */
    private function pdf(array $lines, string $company): string
    {
        $wrapped = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                $wrapped[] = '';

                continue;
            }
            foreach (explode("\n", wordwrap($line, 88, "\n", true)) as $part) {
                $wrapped[] = $part;
            }
        }
        $pages = array_chunk($wrapped, 42);
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids ['.implode(' ', array_map(static fn (int $index): string => (string) (4 + ($index * 2)).' 0 R', array_keys($pages))).'] /Count '.count($pages).' >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        foreach ($pages as $pageIndex => $pageLines) {
            $stream = "q\n0.96 0.97 1 rg\n40 735 515 62 re f\nQ\nBT\n/F1 18 Tf\n50 770 Td\n";
            $stream .= '('.$this->escape(strtoupper($company)).") Tj\n/F1 10 Tf\n0 -20 Td\n";
            foreach ($pageLines as $lineIndex => $line) {
                if ($line === '') {
                    $stream .= "0 -8 Td\n";

                    continue;
                }
                if ($lineIndex > 0) {
                    $stream .= "0 -16 Td\n";
                }
                $stream .= '('.$this->escape($line).") Tj\n";
            }
            $stream .= "ET\n";
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.(5 + ($pageIndex * 2)).' 0 R >>';
            $objects[] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
        }

        return $this->assemble($objects);
    }

    private function assemble(array $objects): string
    {
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($index = 1; $index <= count($objects); $index++) {
            $pdf .= sprintf('%010d 00000 n \n', $offsets[$index]);
        }
        $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";

        return $pdf;
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], preg_replace('/[^\x20-\x7E]/', '?', $value) ?? '');
    }

    private function environment(Payment $payment): string
    {
        $metadata = $payment->metadata ?? [];
        $environment = strtolower(trim((string) ($metadata['environment'] ?? '')));
        if (in_array($environment, ['live', 'test', 'demo'], true)) {
            return $environment;
        }
        if (array_key_exists('livemode', $metadata)) {
            return $metadata['livemode'] ? 'live' : 'test';
        }
        if ($payment->provider === 'demo') {
            return 'demo';
        }

        return 'unknown';
    }
}
