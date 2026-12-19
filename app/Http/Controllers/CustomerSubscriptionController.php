<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\CurrencyService;
use App\Services\CustomerSubscriptionService;
use App\Services\StripePaymentFulfillmentService;
use App\Services\StripeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerSubscriptionController extends Controller
{
    public function start(Request $request, string $plan, CustomerSubscriptionService $subscriptions): RedirectResponse
    {
        $selectedPlan = Plan::where('slug', $plan)->where('is_active', true)->firstOrFail();
        if ($request->user() && ($active = $subscriptions->activeSubscription($request->user())) && $active->plan_id === $selectedPlan->id) {
            return redirect()->route('account.subscription')->with('account_notice', 'That plan is already active on your account.');
        }
        $request->session()->put('pending_plan_slug', $plan);

        return $request->user()
            ? redirect()->route('subscription.checkout')
            : redirect()->guest(route('register'));
    }

    public function checkout(Request $request, StripeService $stripe, StripePaymentFulfillmentService $fulfillment, CurrencyService $currencies): View|RedirectResponse
    {
        if ($request->string('stripe')->toString() === 'return' && $request->filled('session_id')) {
            $session = null;
            $ownershipVerified = false;

            try {
                $session = $stripe->retrieveCheckoutSession($request->string('session_id')->toString());
                abort_unless((int) data_get($session, 'metadata.user_id') === (int) $request->user()->id, 403);
                $ownershipVerified = true;
                $subscription = $fulfillment->fulfillCheckoutSession($session, 'checkout-return:'.$session['id']);
                abort_unless($subscription->status === 'active', 422, 'The Stripe subscription was not activated.');
                $request->session()->forget('pending_plan_slug');

                return redirect()->route('dashboard')->with('account_notice', 'Payment confirmed. Your subscription is active and your invoice has been queued for email.');
            } catch (\Throwable $exception) {
                report($exception);

                if ($ownershipVerified && is_array($session) && ($session['payment_status'] ?? null) === 'paid') {
                    try {
                        $subscription = $fulfillment->fulfillCheckoutSession($session, 'checkout-return-retry:'.$session['id']);
                        if ($subscription->status === 'active') {
                            $request->session()->forget('pending_plan_slug');

                            return redirect()->route('dashboard')->with('account_notice', 'Payment confirmed. Your subscription is active and your invoice email is being finalized.');
                        }
                    } catch (\Throwable $retryException) {
                        report($retryException);
                    }
                }

                return redirect()->route('subscription.checkout')->withErrors(['plan' => 'Stripe confirmed the checkout return, but account activation is still being finalized. Please refresh shortly or contact support.']);
            }
        }

        $plan = Plan::where('slug', $request->session()->get('pending_plan_slug', 'free'))->where('is_active', true)->firstOrFail();

        $stripeSettings = $stripe->settings();

        // Stripe supports the configured provider currency for this checkout; do not present a converted display amount as chargeable.
        $currency = strtoupper((string) ($stripeSettings['currency'] ?? $currencies->current()));

        return view('customer.checkout', ['plan' => $plan, 'paymentConfigured' => $stripeSettings['enabled'] && $stripeSettings['secret_key_present'], 'displayCurrency' => $currency, 'displayMonthlyPrice' => $currencies->convert($plan->monthly_price, $plan->currency ?: 'USD', $currency), 'displayAnnualPrice' => $currencies->convert($plan->annual_price, $plan->currency ?: 'USD', $currency)]);
    }

    public function paidCheckout(Request $request, StripeService $stripe, CustomerSubscriptionService $subscriptions): RedirectResponse
    {
        $plan = Plan::where('slug', $request->session()->get('pending_plan_slug'))->where('is_active', true)->firstOrFail();
        if (($active = $subscriptions->activeSubscription($request->user())) && $active->plan_id === $plan->id) {
            $request->session()->forget('pending_plan_slug');

            return redirect()->route('account.subscription')->with('account_notice', 'That plan is already active on your account.');
        }
        $cycle = $request->validate(['billing_cycle' => ['required', 'in:monthly,annual']])['billing_cycle'];
        try {
            return redirect()->away($stripe->createCheckoutSession($request->user(), $plan, $cycle));
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['plan' => $exception->getMessage()]);
        }
    }

    public function activateFree(Request $request, CustomerSubscriptionService $subscriptions): RedirectResponse
    {
        $plan = Plan::where('slug', $request->session()->get('pending_plan_slug', 'free'))->where('is_active', true)->firstOrFail();
        if ((float) $plan->monthly_price > 0 || (float) $plan->annual_price > 0) {
            return back()->withErrors(['plan' => 'This plan requires a verified payment provider checkout.']);
        }

        $subscriptions->activateFree($request->user(), $plan);
        $request->session()->forget('pending_plan_slug');

        return redirect()->route('dashboard')->with('account_notice', 'Your Free plan is active.');
    }

    public function index(Request $request, CustomerSubscriptionService $subscriptions): View
    {
        $subscription = $subscriptions->activeSubscription($request->user());
        $history = $request->user()->subscriptions()->with('plan')->latest()->paginate(10)->withQueryString();

        return view('customer.subscription', compact('subscription', 'history'));
    }

    public function cancel(Request $request, CustomerSubscriptionService $subscriptions): RedirectResponse
    {
        $subscriptions->cancelAtPeriodEnd($request->user());

        return back()->with('account_notice', 'Automatic renewal is turned off. Your paid access remains available until the current period ends.');
    }

    public function reactivate(Request $request, CustomerSubscriptionService $subscriptions): RedirectResponse
    {
        $subscriptions->reactivate($request->user());

        return back()->with('account_notice', 'Your subscription will renew normally.');
    }
}
