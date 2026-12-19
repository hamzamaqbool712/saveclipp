<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $invoices = $request->user()->invoices()->with('items')->latest('issue_date')->paginate(12)->withQueryString();

        return view('customer.invoices', compact('invoices'));
    }

    public function show(Request $request, Invoice $invoice): View
    {
        abort_unless($invoice->user_id === $request->user()->id, 404);
        $invoice->load(['items', 'user']);

        return view('customer.invoice', compact('invoice'));
    }

    public function download(Request $request, Invoice $invoice, InvoiceService $invoices): StreamedResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 404);
        $path = $invoices->ensurePdf($invoice);

        return response()->streamDownload(static function () use ($path): void {
            readfile($path);
        }, $invoice->invoice_number.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function email(Request $request, Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 404);
        $invoices->send($invoice);

        return back()->with('account_notice', 'Invoice email queued to your account address.');
    }
}
