<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\StripeWebhookEvent;
use App\Models\Subscription;
use App\Models\User;
use App\Services\EmailTemplateService;
use App\Services\StripePaymentFulfillmentService;
use App\Services\StripeService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeService $stripe, EmailTemplateService $emails, StripePaymentFulfillmentService $fulfillment): Response
    {
        try {
            $event = $stripe->verifySignature($request->getContent(), (string) $request->header('Stripe-Signature'));
            DB::transaction(function () use ($event, $emails, $fulfillment): void {
                $record = StripeWebhookEvent::query()->where('event_id', $event['id'])->lockForUpdate()->first();
                if (! $record) {
                    $record = StripeWebhookEvent::create(['event_id' => $event['id'], 'event_type' => $event['type'], 'payload' => $event]);
                }
                if ($record->processed_at) {
                    return;
                }
                $object = $event['data']['object'] ?? [];
                if (in_array($event['type'], ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true) && ($object['payment_status'] ?? null) === 'paid') {
                    $fulfillment->fulfillCheckoutSession($object, $event['id']);
                }
                if (in_array($event['type'], ['invoice.payment_failed', 'checkout.session.async_payment_failed'], true)) {
                    $user = User::where('email', $object['customer_email'] ?? $object['customer_details']['email'] ?? '')->first();
                    if ($user) {
                        Payment::updateOrCreate(['provider_payment_id' => $object['payment_intent'] ?? $object['id'] ?? $event['id']], ['user_id' => $user->id, 'provider' => 'stripe', 'amount' => ((int) ($object['amount_due'] ?? $object['amount_total'] ?? 0)) / 100, 'currency' => strtoupper($object['currency'] ?? 'USD'), 'status' => 'failed', 'metadata' => ['event_id' => $event['id'], 'environment' => ($object['livemode'] ?? true) ? 'live' : 'test']]);
                        $emails->queue('payment_failed', $user->email, ['user_name' => $user->name, 'user_email' => $user->email, 'payment_amount' => number_format(((int) ($object['amount_due'] ?? $object['amount_total'] ?? 0)) / 100, 2).' '.strtoupper($object['currency'] ?? 'USD'), 'support_email' => config('mail.from.address')], 'Payments · failed');
                        if ($event['type'] === 'invoice.payment_failed' && ! empty($object['id'])) {
                            $invoice = Invoice::firstOrCreate(['stripe_invoice_id' => $object['id']], [
                                'user_id' => $user->id, 'invoice_number' => $object['number'] ?? 'STRIPE-'.$object['id'], 'provider' => 'stripe', 'status' => 'unpaid',
                                'currency' => strtoupper($object['currency'] ?? 'USD'), 'subtotal' => ((int) ($object['subtotal'] ?? $object['amount_due'] ?? 0)) / 100,
                                'total' => ((int) ($object['amount_due'] ?? 0)) / 100, 'amount_paid' => 0,
                                'issue_date' => ! empty($object['created']) ? now()->setTimestamp((int) $object['created'])->toDateString() : today(),
                                'due_date' => ! empty($object['due_date']) ? now()->setTimestamp((int) $object['due_date'])->toDateString() : null,
                                'metadata' => ['stripe_event_id' => $event['id']],
                            ]);
                            if ($invoice->items()->doesntExist()) {
                                InvoiceItem::create(['invoice_id' => $invoice->id, 'description' => 'Stripe subscription charge', 'quantity' => 1, 'unit_price' => $invoice->total, 'subtotal' => $invoice->total, 'total' => $invoice->total]);
                            }
                        }
                    }
                }
                if (in_array($event['type'], ['invoice.paid', 'invoice.payment_succeeded'], true) && ! empty($object['id'])) {
                    $subscription = Subscription::query()->where('provider_subscription_id', $object['subscription'] ?? '')->with('user')->first();
                    $user = $subscription?->user ?: User::where('email', $object['customer_email'] ?? '')->first();
                    if ($user) {
                        $total = ((int) ($object['amount_paid'] ?? $object['amount_total'] ?? 0)) / 100;
                        $invoice = Invoice::firstOrCreate(['stripe_invoice_id' => $object['id']], [
                            'user_id' => $user->id, 'subscription_id' => $subscription?->id, 'provider' => 'stripe', 'status' => 'paid',
                            'invoice_number' => $object['number'] ?? 'STRIPE-'.$object['id'], 'currency' => strtoupper($object['currency'] ?? 'USD'),
                            'subtotal' => ((int) ($object['subtotal'] ?? $object['amount_paid'] ?? 0)) / 100, 'total' => $total, 'amount_paid' => $total,
                            'issue_date' => ! empty($object['created']) ? now()->setTimestamp((int) $object['created'])->toDateString() : today(),
                            'paid_at' => now(), 'metadata' => ['stripe_event_id' => $event['id']],
                        ]);
                        if ($invoice->items()->doesntExist()) {
                            InvoiceItem::create(['invoice_id' => $invoice->id, 'description' => 'Stripe subscription payment', 'quantity' => 1, 'unit_price' => $total, 'subtotal' => $total, 'total' => $total]);
                        }
                    }
                }
                if ($event['type'] === 'customer.subscription.deleted') {
                    $subscription = Subscription::where('provider_subscription_id', $object['id'] ?? '')->with(['user', 'plan'])->first();
                    $subscription?->update(['status' => 'cancelled', 'cancel_at_period_end' => false]);
                    if ($subscription?->user) {
                        $emails->queue('subscription_cancelled', $subscription->user->email, ['user_name' => $subscription->user->name, 'user_email' => $subscription->user->email, 'plan_name' => $subscription->plan?->name ?? 'your plan', 'expiry_date' => now()->toFormattedDateString(), 'support_email' => config('mail.from.address')], 'Subscription · cancelled');
                    }
                }
                $record->update(['processed_at' => now()]);
            });

            return response()->noContent();
        } catch (\Throwable $exception) {
            report($exception);

            return response('Webhook rejected', 400);
        }
    }
}
