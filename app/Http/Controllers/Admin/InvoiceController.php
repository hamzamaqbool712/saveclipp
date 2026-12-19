<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $query = Invoice::query()->with('user:id,name,email')->when($search, fn ($builder) => $builder->where(fn ($inner) => $inner->where('invoice_number', 'like', "%{$search}%")->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))->when(in_array($status, ['draft', 'issued', 'paid', 'unpaid', 'overdue', 'void'], true), fn ($builder) => $builder->where('status', $status))->when($request->filled('date_from'), fn ($builder) => $builder->whereDate('issue_date', '>=', $request->date('date_from')))->when($request->filled('date_to'), fn ($builder) => $builder->whereDate('issue_date', '<=', $request->date('date_to')))->latest('issue_date')->latest('id');
        $invoices = $query->paginate(15)->withQueryString();
        $all = Invoice::query();
        $summary = ['total' => (clone $all)->count(), 'paid' => (clone $all)->where('status', 'paid')->count(), 'unpaid' => (clone $all)->whereIn('status', ['issued', 'unpaid'])->count(), 'overdue' => (clone $all)->where('status', 'overdue')->count(), 'amount' => (float) (clone $all)->sum('total')];

        return view('admin.invoices.index', compact('invoices', 'summary', 'search', 'status'));
    }

    public function create(Request $request): View
    {
        $users = User::query()->where('is_admin', false)->orderBy('name')->get(['id', 'name', 'email']);
        $selectedUser = $users->firstWhere('id', $request->integer('user_id'));

        return view('admin.invoices.create', compact('users', 'selectedUser'));
    }

    public function store(Request $request, InvoiceService $invoices): RedirectResponse
    {
        $data = $this->validated($request);
        $user = User::query()->whereKey($data['user_id'])->where('is_admin', false)->firstOrFail();
        $invoice = $invoices->createDraft($user, $data);
        if ($request->boolean('issue')) {
            $invoices->issue($invoice, $request->boolean('send'));
        }

        return redirect()->route('admin.invoices.show', $invoice)->with('notice', $request->boolean('issue') ? 'Invoice issued.' : 'Invoice saved as draft.');
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['user', 'items', 'payment', 'subscription.plan']);
        $invoiceSettings = SiteSetting::query()->whereIn('key', ['invoice_company_legal_name', 'invoice_company_address', 'invoice_registration_number', 'invoice_tax_registration_number', 'invoice_billing_email', 'invoice_payment_instructions', 'invoice_footer_notes'])->pluck('value', 'key');

        return view('admin.invoices.show', compact('invoice', 'invoiceSettings'));
    }

    public function issue(Request $request, Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        $invoices->issue($invoice, $request->boolean('send'));

        return back()->with('notice', $request->boolean('send') ? 'Invoice issued and queued for email.' : 'Invoice issued.');
    }

    public function send(Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        $invoices->send($invoice);

        return back()->with('notice', 'Invoice email queued.');
    }

    public function download(Invoice $invoice, InvoiceService $invoices): StreamedResponse
    {
        $path = $invoices->ensurePdf($invoice);

        return response()->streamDownload(static function () use ($path): void {
            readfile($path);
        }, $invoice->invoice_number.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function preview(Invoice $invoice, InvoiceService $invoices): BinaryFileResponse
    {
        $path = $invoices->ensurePdf($invoice);

        return response()->file($path, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$invoice->invoice_number.'.pdf"']);
    }

    public function recordPayment(Request $request, Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        $reference = $request->validate(['reference' => ['required', 'string', 'max:120']])['reference'];
        $invoices->recordPayment($invoice, null, $reference);

        return back()->with('notice', 'Manual payment recorded.');
    }

    public function void(Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        $invoices->void($invoice);

        return back()->with('notice', 'Invoice voided and retained for audit history.');
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->isMutable(), 422, 'Issued invoices cannot be deleted. Void the invoice instead.');
        $invoice->delete();

        return redirect()->route('admin.invoices.index')->with('notice', 'Draft invoice deleted.');
    }

    public function export(Request $request): StreamedResponse
    {
        $query = Invoice::query()->with('user:id,name,email')->when($request->filled('status'), fn ($builder) => $builder->where('status', $request->string('status')->toString()))->latest('issue_date');

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Invoice number', 'Customer', 'Email', 'Amount', 'Currency', 'Issue date', 'Due date', 'Status']);
            $query->lazyById(500)->each(static function (Invoice $invoice) use ($handle): void {
                fputcsv($handle, [$invoice->invoice_number, $invoice->user?->name, $invoice->user?->email, $invoice->total, $invoice->currency, $invoice->issue_date?->toDateString(), $invoice->due_date?->toDateString(), $invoice->status]);
            });
            fclose($handle);
        }, 'viddownloader-invoices.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'], 'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'issue_date' => ['nullable', 'date'], 'due_date' => ['nullable', 'date', 'after_or_equal:issue_date'], 'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'], 'payment_instructions' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'], 'items.*.description' => ['required', 'string', 'max:500'], 'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'], 'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'], 'items.*.discount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'issue' => ['sometimes', 'boolean'], 'send' => ['sometimes', 'boolean'],
        ]);
    }
}
