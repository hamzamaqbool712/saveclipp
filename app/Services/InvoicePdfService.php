<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Storage;

class InvoicePdfService
{
    public function generate(Invoice $invoice): string
    {
        $invoice->loadMissing(['user', 'items']);
        $settings = SiteSetting::query()->whereIn('key', [
            'website_name', 'invoice_company_legal_name', 'invoice_company_address', 'invoice_registration_number',
            'invoice_tax_registration_number', 'invoice_billing_email', 'invoice_payment_instructions',
            'invoice_footer_notes', 'invoice_accent_color',
        ])->pluck('value', 'key');
        $lines = [
            strtoupper((string) ($settings->get('invoice_company_legal_name') ?: ($settings->get('website_name') ?: config('app.name')))),
            (string) $settings->get('invoice_company_address'),
            $settings->get('invoice_billing_email') ? 'Billing: '.$settings->get('invoice_billing_email') : '',
            '',
            'INVOICE',
            'Invoice number: '.$invoice->invoice_number,
            'Status: '.strtoupper($invoice->status),
            'Issue date: '.($invoice->issue_date?->format('M j, Y') ?: 'Draft'),
            'Due date: '.($invoice->due_date?->format('M j, Y') ?: 'Due on receipt'),
            'Payment date: '.($invoice->paid_at?->format('M j, Y') ?: '—'),
            '',
            'BILLED TO',
            $invoice->user?->name ?: 'Customer',
            $invoice->user?->email ?: '—',
            '',
            'ITEMS',
        ];
        foreach ($invoice->items as $item) {
            $quantity = fmod((float) $item->quantity, 1) === 0.0 ? number_format((float) $item->quantity, 0) : number_format((float) $item->quantity, 3);
            $lines[] = sprintf('%s | Qty %s | Unit %s | Discount %s | Tax %s | Total %s %s', $item->description, $quantity, number_format((float) $item->unit_price, 2), number_format((float) $item->discount, 2), number_format((float) $item->tax, 2), number_format((float) $item->total, 2), strtoupper($invoice->currency));
        }
        $lines[] = '';
        $lines[] = 'Subtotal: '.number_format((float) $invoice->subtotal, 2).' '.strtoupper($invoice->currency);
        $lines[] = 'Discount: '.number_format((float) $invoice->discount, 2).' '.strtoupper($invoice->currency);
        $lines[] = 'Tax: '.number_format((float) $invoice->tax, 2).' '.strtoupper($invoice->currency);
        $lines[] = 'Grand total: '.number_format((float) $invoice->total, 2).' '.strtoupper($invoice->currency);
        $lines[] = 'Amount paid: '.number_format((float) $invoice->amount_paid, 2).' '.strtoupper($invoice->currency);
        $lines[] = 'Balance due: '.number_format(max(0, (float) $invoice->total - (float) $invoice->amount_paid), 2).' '.strtoupper($invoice->currency);
        if ($settings->get('invoice_registration_number')) {
            $lines[] = 'Registration no.: '.$settings->get('invoice_registration_number');
        }
        if ($settings->get('invoice_tax_registration_number')) {
            $lines[] = 'Tax no.: '.$settings->get('invoice_tax_registration_number');
        }
        if ($settings->get('invoice_payment_instructions')) {
            $lines[] = '';
            $lines[] = 'Payment instructions: '.$settings->get('invoice_payment_instructions');
        }
        if ($settings->get('invoice_footer_notes')) {
            $lines[] = '';
            $lines[] = $settings->get('invoice_footer_notes');
        }

        $path = 'invoices/'.str($invoice->invoice_number)->slug('_').'.pdf';
        Storage::disk('local')->put($path, $this->pdf($lines));
        $invoice->forceFill(['pdf_path' => $path])->saveQuietly();

        return Storage::disk('local')->path($path);
    }

    /** @param array<int, string> $lines */
    private function pdf(array $lines): string
    {
        $pages = array_chunk($lines, 42);
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids ['.implode(' ', array_map(static fn (int $index): string => (string) (4 + ($index * 2)).' 0 R', array_keys($pages))).'] /Count '.count($pages).' >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        foreach ($pages as $pageIndex => $pageLines) {
            $stream = "BT\n/F1 10 Tf\n50 790 Td\n14 TL\n";
            foreach ($pageLines as $line) {
                $safe = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], preg_replace('/[^\x20-\x7E]/', '?', (string) $line) ?? '');
                $stream .= '('.$safe.') Tj T*'."\n";
            }
            $stream .= "ET\n";
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.(5 + ($pageIndex * 2)).' 0 R >>';
            $objects[] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
        }
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf('%010d 00000 n \n', $offsets[$i]);
        }
        $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";

        return $pdf;
    }
}
