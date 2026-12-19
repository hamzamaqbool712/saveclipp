<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Plan;
use App\Services\PaymentReceiptPdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $query = $this->query($filters);
        $payments = (clone $query)->paginate(15)->withQueryString();
        $summaryQuery = $this->query($filters);
        $productionRevenueQuery = (clone $summaryQuery)->where(function (Builder $query): void {
            $query->where('metadata->environment', 'live')
                ->orWhere(function (Builder $legacyQuery): void {
                    $legacyQuery->whereNull('metadata->environment')->where('metadata->livemode', true);
                });
        });
        $summary = [
            'revenue' => (float) $productionRevenueQuery->whereIn('status', ['paid', 'succeeded', 'complete', 'completed'])->sum('amount'),
            'transactions' => (clone $summaryQuery)->count(),
            'refunded' => (clone $summaryQuery)->whereIn('status', ['refunded', 'partially_refunded'])->count(),
            'failed' => (clone $summaryQuery)->whereIn('status', ['failed', 'declined', 'canceled', 'cancelled'])->count(),
        ];

        return view('admin.payments.index', ['payments' => $payments, 'summary' => $summary, 'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name']), ...$filters]);
    }

    public function show(Payment $payment): View
    {
        $payment->load(['user:id,name,email', 'subscription:id,user_id,plan_id,billing_cycle', 'subscription.plan:id,name', 'invoices:id,payment_id,invoice_number,status,total,amount_paid,currency,issue_date,paid_at']);

        return view('admin.payments.show', ['payment' => $payment, 'environment' => $this->environment($payment)]);
    }

    public function receipt(Payment $payment, PaymentReceiptPdfService $receipts): StreamedResponse
    {
        $path = $receipts->generate($payment);

        return response()->streamDownload(static function () use ($path): void {
            readfile($path);
        }, 'receipt-'.($payment->provider_payment_id ?: $payment->id).'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $query = $this->query($filters);

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Payment ID', 'Customer', 'Plan', 'Amount', 'Currency', 'Provider', 'Environment', 'Status', 'Paid At']);
            $query->lazyById(500)->each(function (Payment $payment) use ($handle): void {
                fputcsv($handle, [
                    $payment->provider_payment_id ?: $payment->id,
                    $payment->user?->email,
                    $payment->subscription?->plan?->name,
                    $payment->amount,
                    $payment->currency,
                    $payment->provider,
                    $this->environment($payment),
                    $payment->status,
                    $payment->paid_at?->toIso8601String(),
                ]);
            });
            fclose($handle);
        }, 'viddownloader-payments.csv', ['Content-Type' => 'text/csv']);
    }

    /** @param array<string, string> $filters */
    private function query(array $filters): Builder
    {
        return Payment::query()
            ->with(['user:id,name,email', 'subscription.plan:id,name'])
            ->when($filters['search'], function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $searchQuery->where('provider_payment_id', 'like', "%{$search}%")
                        ->orWhereHas('user', fn (Builder $user): Builder => $user->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
                });
            })
            ->when($filters['status'], fn (Builder $query): Builder => $query->where('status', $filters['status']))
            ->when($filters['provider'], fn (Builder $query): Builder => $query->where('provider', $filters['provider']))
            ->when($filters['plan'], fn (Builder $query): Builder => $query->whereHas('subscription.plan', fn (Builder $plan): Builder => $plan->whereKey($filters['plan'])))
            ->when($filters['environment'], fn (Builder $query): Builder => $query->where('metadata->environment', $filters['environment']))
            ->when($filters['date_from'], fn (Builder $query): Builder => $query->whereDate('paid_at', '>=', $filters['date_from']))
            ->when($filters['date_to'], fn (Builder $query): Builder => $query->whereDate('paid_at', '<=', $filters['date_to']))
            ->latest();
    }

    /** @return array<string, string> */
    private function filters(Request $request): array
    {
        return [
            'search' => trim($request->string('q')->toString()),
            'status' => $request->string('status')->toString(),
            'provider' => $request->string('provider')->toString(),
            'plan' => $request->string('plan')->toString(),
            'environment' => $request->string('environment')->toString(),
            'date_from' => $request->date('date_from')?->toDateString() ?: '',
            'date_to' => $request->date('date_to')?->toDateString() ?: '',
        ];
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
