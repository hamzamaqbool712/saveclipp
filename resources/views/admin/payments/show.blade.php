@extends('layouts.admin')

@section('content')
@php($providerReference = $payment->provider_payment_id ?: '')
<div class="admin-detail-breadcrumbs">
    <a href="{{ route('admin.payments.index') }}"><i data-lucide="credit-card"></i> Payments</a>
    <i data-lucide="chevron-right"></i>
    <span>Transaction details</span>
</div>

<div class="admin-page-heading admin-detail-heading">
    <div>
        <p class="admin-eyebrow">Payment details</p>
        <h1>Payment #{{ str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT) }}</h1>
        <p>Verified provider data and billing activity for this transaction.</p>
    </div>
    <div class="admin-detail-actions">
        <a class="admin-secondary-button" href="{{ route('admin.payments.index') }}"><i data-lucide="arrow-left"></i> Back to payments</a>
        <a class="admin-primary-button" href="{{ route('admin.payments.receipt', $payment) }}"><i data-lucide="download"></i> Receipt PDF</a>
    </div>
</div>

<article class="billing-detail-card payment-detail-card">
    <div class="billing-card-heading">
        <div><span class="billing-kicker">Transaction details</span><h2>Payment summary</h2></div>
        <span class="admin-status status-{{ $payment->status }}"><i data-lucide="circle-check"></i> {{ ucfirst($payment->status) }}</span>
    </div>
    <div class="payment-amount-panel">
        <div><span>Payment amount</span><strong>{{ strtoupper($payment->currency ?: 'USD') }} {{ number_format((float) $payment->amount, 2) }}</strong><small>{{ $payment->paid_at?->format('F j, Y · g:i A') ?: 'Payment date unavailable' }}</small></div>
        <span class="billing-status billing-status-{{ $payment->status }}">{{ ucfirst($payment->status) }}</span>
    </div>

    <div class="billing-detail-grid billing-detail-grid-two">
        <section class="billing-info-card">
            <div class="billing-section-title"><i data-lucide="user-round"></i><h3>Customer details</h3></div>
            <dl class="billing-definition-list">
                <div><dt>Customer name</dt><dd>{{ $payment->user?->name ?: 'Guest customer' }}</dd></div>
                <div><dt>Email address</dt><dd class="break-anywhere">{{ $payment->user?->email ?: '—' }}</dd></div>
                <div><dt>Subscription</dt><dd>{{ $payment->subscription?->plan?->name ?: '—' }}{{ $payment->subscription?->billing_cycle ? ' · '.ucfirst($payment->subscription->billing_cycle) : '' }}</dd></div>
            </dl>
            @if($payment->user)<a class="billing-inline-link" href="{{ route('admin.users.show', $payment->user) }}">View customer <i data-lucide="arrow-up-right"></i></a>@endif
        </section>
        <section class="billing-info-card">
            <div class="billing-section-title"><i data-lucide="credit-card"></i><h3>Payment information</h3></div>
            <dl class="billing-definition-list">
                <div><dt>Payment provider</dt><dd>{{ ucfirst($payment->provider ?: '—') }}</dd></div>
                <div><dt>Environment</dt><dd><span class="billing-environment billing-environment-{{ $environment }}">{{ ucfirst($environment) }} mode</span></dd></div>
                <div><dt>Currency</dt><dd>{{ strtoupper($payment->currency ?: 'USD') }}</dd></div>
            </dl>
        </section>
    </div>

    <section class="billing-reference-card">
        <div class="billing-reference-copy"><span class="billing-section-label">Transaction reference</span><strong id="payment-reference" class="billing-reference-value" title="{{ $providerReference ?: 'No provider reference' }}">{{ $providerReference ? str($providerReference)->limit(34) : 'No provider reference' }}</strong></div>
        @if($payment->provider_payment_id)
            <button type="button" class="billing-copy-button" data-copy-payment-reference data-copy-value="{{ $payment->provider_payment_id }}" aria-label="Copy transaction reference" title="Copy transaction reference"><span data-copy-icon><i data-lucide="copy"></i></span><span class="billing-copy-tooltip" data-copy-tooltip>Copy</span></button>
        @endif
    </section>

    @if($payment->invoices->isNotEmpty())
        <section class="billing-subsection">
            <div class="billing-card-heading"><div><span class="billing-kicker">Billing records</span><h2>Linked invoices</h2></div><span class="billing-count">{{ $payment->invoices->count() }}</span></div>
            <div class="billing-table-wrap"><table class="billing-table"><thead><tr><th>Invoice</th><th>Status</th><th>Issued</th><th class="text-right">Total</th><th></th></tr></thead><tbody>
                @foreach($payment->invoices as $invoice)
                    <tr><td><a class="billing-table-link" href="{{ route('admin.invoices.show', $invoice) }}">{{ $invoice->invoice_number }}</a></td><td><span class="admin-status status-{{ $invoice->status }}">{{ ucfirst($invoice->status) }}</span></td><td>{{ $invoice->issue_date?->format('M j, Y') ?: '—' }}</td><td class="text-right">{{ strtoupper($invoice->currency) }} {{ number_format((float) $invoice->total, 2) }}</td><td class="text-right"><a class="billing-icon-link" href="{{ route('admin.invoices.show', $invoice) }}" aria-label="View invoice"><i data-lucide="arrow-up-right"></i></a></td></tr>
                @endforeach
            </tbody></table></div>
        </section>
    @endif

    <section class="billing-subsection">
        <div class="billing-card-heading"><div><span class="billing-kicker">Audit trail</span><h2>Transaction activity</h2></div></div>
        <ol class="billing-timeline">
            <li><span><i data-lucide="file-plus-2"></i></span><div><strong>Payment record created</strong><small>{{ $payment->created_at?->format('M j, Y · g:i A') ?: '—' }}</small></div></li>
            @if($payment->paid_at)<li><span class="is-success"><i data-lucide="circle-check"></i></span><div><strong>Payment {{ strtolower($payment->status) }}</strong><small>{{ $payment->paid_at->format('M j, Y · g:i A') }}</small></div></li>@endif
            @if($payment->invoices->isNotEmpty())<li><span><i data-lucide="file-text"></i></span><div><strong>{{ $payment->invoices->count() === 1 ? 'Invoice linked' : 'Invoices linked' }}</strong><small>{{ $payment->invoices->pluck('invoice_number')->join(', ') }}</small></div></li>@endif
        </ol>
    </section>
</article>
@endsection
