@if($payments->isEmpty())
    <div class="admin-empty-state"><i data-lucide="credit-card"></i><p>No payment records for this user.</p></div>
@else
    <table class="admin-table user-history-table">
        <thead><tr><th>Payment</th><th>Plan</th><th>Provider</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead>
        <tbody>
            @foreach($payments as $payment)
                <tr>
                    <td><strong>{{ $payment->provider_payment_id ?: '#'.$payment->id }}</strong></td>
                    <td>{{ $payment->subscription?->plan?->name ?: '—' }}</td>
                    <td>{{ ucfirst($payment->provider ?: '—') }}</td>
                    <td>{{ strtoupper($payment->currency ?: 'USD') }} {{ number_format((float) $payment->amount, 2) }}</td>
                    <td><span class="admin-status status-{{ $payment->status }}">{{ ucfirst($payment->status) }}</span></td>
                    <td>{{ $payment->paid_at?->format('M j, Y H:i') ?: 'Pending' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
