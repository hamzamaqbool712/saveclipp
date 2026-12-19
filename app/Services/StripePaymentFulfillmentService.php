<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class StripePaymentFulfillmentService
{
    public function __construct(private readonly EmailTemplateService $emails, private readonly InvoiceService $invoices, private readonly SiteBrandingService $branding) {}

    /** @param array<string, mixed> $session */
    public function fulfillCheckoutSession(array $session, ?string $eventId = null): Subscription
    {
        if (($session['payment_status'] ?? null) !== 'paid') {
            throw new RuntimeException('The Stripe checkout session is not paid.');
        }

        $userId = (int) data_get($session, 'metadata.user_id', 0);
        $planId = (int) data_get($session, 'metadata.plan_id', 0);
        $providerSubscription = $session['subscription'] ?? null;
        $providerSubscriptionId = is_array($providerSubscription)
            ? (string) ($providerSubscription['id'] ?? '')
            : (string) $providerSubscription;
        $providerPaymentId = (string) ($session['payment_intent'] ?? $session['id'] ?? '');
        if ($userId < 1 || $planId < 1 || $providerSubscriptionId === '' || $providerPaymentId === '') {
            throw new RuntimeException('Stripe checkout metadata is incomplete.');
        }

        $user = User::query()->findOrFail($userId);
        $plan = Plan::query()->findOrFail($planId);
        $billingCycle = (string) data_get($session, 'metadata.billing_cycle', 'monthly');
        $amount = ((int) ($session['amount_total'] ?? 0)) / 100;
        $currency = strtoupper((string) ($session['currency'] ?? 'USD'));
        $alreadyPaid = false;

        /** @var array{subscription: Subscription, payment: Payment, invoice: Invoice} $result */
        $result = DB::transaction(function () use ($session, $eventId, $user, $plan, $providerSubscriptionId, $providerPaymentId, $billingCycle, $amount, $currency, &$alreadyPaid): array {
            $subscription = Subscription::query()->where('provider_subscription_id', $providerSubscriptionId)->lockForUpdate()->first();
            if (! $subscription) {
                $subscription = new Subscription(['provider_subscription_id' => $providerSubscriptionId]);
            }

            $subscription->fill([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'provider' => 'stripe',
                'status' => 'active',
                'billing_cycle' => in_array($billingCycle, ['monthly', 'annual'], true) ? $billingCycle : 'monthly',
                'current_period_start' => now(),
                'current_period_end' => $billingCycle === 'annual' ? now()->addYear() : now()->addMonth(),
                'cancel_at_period_end' => false,
            ])->save();

            $payment = Payment::query()->where('provider_payment_id', $providerPaymentId)->lockForUpdate()->first();
            $alreadyPaid = $payment?->status === 'paid';
            $payment ??= new Payment(['provider_payment_id' => $providerPaymentId]);
            $payment->fill([
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'provider' => 'stripe',
                'amount' => $amount,
                'currency' => $currency,
                'status' => 'paid',
                'paid_at' => $payment->paid_at ?: now(),
                'metadata' => array_merge($payment->metadata ?? [], ['checkout_session_id' => $session['id'] ?? null, 'event_id' => $eventId, 'environment' => ($session['livemode'] ?? true) ? 'live' : 'test']),
            ])->save();

            $stripeInvoiceId = (string) ($session['invoice'] ?? 'checkout:'.($session['id'] ?? Str::uuid()->toString()));
            $invoice = Invoice::query()->where('stripe_invoice_id', $stripeInvoiceId)->lockForUpdate()->first();
            if (! $invoice) {
                $invoice = Invoice::create([
                    'user_id' => $user->id,
                    'subscription_id' => $subscription->id,
                    'payment_id' => $payment->id,
                    'invoice_number' => 'STRIPE-'.Str::upper(Str::random(12)),
                    'stripe_invoice_id' => $stripeInvoiceId,
                    'provider' => 'stripe',
                    'status' => 'paid',
                    'currency' => $currency,
                    'subtotal' => $amount,
                    'total' => $amount,
                    'amount_paid' => $amount,
                    'issue_date' => today(),
                    'paid_at' => now(),
                    'metadata' => ['checkout_session_id' => $session['id'] ?? null, 'event_id' => $eventId],
                ]);
            } else {
                $invoice->update(['user_id' => $user->id, 'subscription_id' => $subscription->id, 'payment_id' => $payment->id, 'status' => 'paid', 'amount_paid' => $amount, 'paid_at' => $invoice->paid_at ?: now()]);
            }

            if ($invoice->items()->doesntExist()) {
                InvoiceItem::create(['invoice_id' => $invoice->id, 'description' => $this->branding->name().' '.$plan->name.' subscription', 'quantity' => 1, 'unit_price' => $amount, 'subtotal' => $amount, 'total' => $amount]);
            }

            return compact('subscription', 'payment', 'invoice');
        });

        if (! $alreadyPaid) {
            $this->queueEmailSafely('subscription_activated', $user->email, [
                'user_name' => $user->name,
                'user_email' => $user->email,
                'plan_name' => $plan->name,
                'subscription_price' => number_format($amount, 2).' '.$currency,
                'dashboard_url' => route('dashboard'),
                'support_email' => config('mail.from.address'),
            ], 'Subscription · activated');
            $this->queueEmailSafely('payment_successful', $user->email, [
                'user_name' => $user->name,
                'user_email' => $user->email,
                'payment_amount' => number_format($amount, 2).' '.$currency,
                'transaction_id' => $providerPaymentId,
                'support_email' => config('mail.from.address'),
            ], 'Payments · successful');
        }

        $invoice = $result['invoice']->fresh();
        if (! data_get($invoice->metadata, 'invoice_email_queued_at')) {
            try {
                $this->invoices->send($invoice);
                $invoice->update(['metadata' => array_merge($invoice->metadata ?? [], ['invoice_email_queued_at' => now()->toIso8601String()])]);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return $result['subscription']->fresh();
    }

    /**
     * Notification delivery must not turn a paid checkout into a failed activation.
     * The subscription, payment and invoice are already durable at this point.
     *
     * @param  array<string, mixed>  $variables
     */
    private function queueEmailSafely(string $template, string $recipient, array $variables, string $event): void
    {
        try {
            $this->emails->queue($template, $recipient, $variables, $event);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
