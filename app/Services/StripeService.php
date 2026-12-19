<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\SiteSetting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class StripeService
{
    public function __construct(private readonly SiteBrandingService $branding) {}

    public function settings(): array
    {
        $values = SiteSetting::whereIn('key', ['stripe_enabled', 'stripe_mode', 'stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret', 'stripe_currency'])->pluck('value', 'key');

        $secret = $this->decrypt($values->get('stripe_secret_key'));
        $webhook = $this->decrypt($values->get('stripe_webhook_secret'));

        return [
            'enabled' => ($values->get('stripe_enabled') ?? (config('services.stripe.enabled') ? '1' : '0')) === '1',
            'mode' => $values->get('stripe_mode') ?: config('services.stripe.mode', 'test'),
            'publishable_key' => $values->get('stripe_publishable_key') ?: config('services.stripe.publishable_key', ''),
            'secret_key_present' => (bool) $secret,
            'webhook_secret_present' => (bool) $webhook,
            'secret_key_masked' => $secret ? '••••••'.substr($secret, -4) : '',
            'webhook_secret_masked' => $webhook ? '••••••'.substr($webhook, -4) : '',
            'currency' => strtolower($values->get('stripe_currency') ?: config('services.stripe.currency', 'usd')),
        ];
    }

    public function createCheckoutSession(User $user, Plan $plan, string $billingCycle): string
    {
        $settings = $this->credentials();
        if (! $settings['enabled'] || ! $settings['secret_key']) {
            throw new RuntimeException('Stripe is not configured for paid checkout.');
        }
        $amount = (int) round((float) ($billingCycle === 'annual' ? $plan->annual_price : $plan->monthly_price) * 100);
        $interval = $billingCycle === 'annual' ? 'year' : 'month';
        $response = Http::withToken($settings['secret_key'])->asForm()->post('https://api.stripe.com/v1/checkout/sessions', [
            'mode' => 'subscription',
            'success_url' => route('subscription.checkout').'?stripe=return&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('subscription.checkout'),
            'customer_email' => $user->email,
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => $settings['currency'],
            'line_items[0][price_data][unit_amount]' => $amount,
            'line_items[0][price_data][recurring][interval]' => $interval,
            'line_items[0][price_data][product_data][name]' => $this->branding->name().' '.$plan->name,
            'metadata[user_id]' => $user->id,
            'metadata[plan_id]' => $plan->id,
            'metadata[billing_cycle]' => $billingCycle,
            'client_reference_id' => (string) $user->id,
        ]);
        $response->throw();

        return (string) $response->json('url');
    }

    /** @return array<string, mixed> */
    public function retrieveCheckoutSession(string $sessionId): array
    {
        if (! preg_match('/^cs_[A-Za-z0-9_]+$/', $sessionId)) {
            throw new RuntimeException('The Stripe checkout session is invalid.');
        }

        $settings = $this->credentials();
        if (! $settings['enabled'] || ! $settings['secret_key']) {
            throw new RuntimeException('Stripe is not configured for paid checkout.');
        }

        return Http::withToken($settings['secret_key'])->get('https://api.stripe.com/v1/checkout/sessions/'.$sessionId)->throw()->json();
    }

    public function testConnection(): array
    {
        $settings = $this->credentials();
        if (! $settings['secret_key']) {
            throw new RuntimeException('Save a Stripe secret key first.');
        }
        $response = Http::withToken($settings['secret_key'])->get('https://api.stripe.com/v1/account');
        $response->throw();

        return ['id' => $response->json('id'), 'livemode' => (bool) $response->json('livemode')];
    }

    /** @return array<string, mixed> */
    public function changeSubscription(Subscription $subscription, Plan $plan, string $billingCycle): array
    {
        $settings = $this->credentials();
        if (! $settings['enabled'] || ! $settings['secret_key'] || $subscription->provider !== 'stripe' || ! $subscription->provider_subscription_id) {
            throw new RuntimeException('A Stripe-managed subscription and configured Stripe credentials are required.');
        }
        $subscriptionResponse = Http::withToken($settings['secret_key'])->get('https://api.stripe.com/v1/subscriptions/'.$subscription->provider_subscription_id)->throw();
        $itemId = $subscriptionResponse->json('items.data.0.id');
        if (! $itemId) {
            throw new RuntimeException('Stripe subscription has no editable subscription item.');
        }
        $amount = (int) round((float) ($billingCycle === 'annual' ? $plan->annual_price : $plan->monthly_price) * 100);
        $interval = $billingCycle === 'annual' ? 'year' : 'month';
        $product = Http::withToken($settings['secret_key'])->asForm()->post('https://api.stripe.com/v1/products', ['name' => $this->branding->name().' '.$plan->name])->throw();
        $price = Http::withToken($settings['secret_key'])->asForm()->post('https://api.stripe.com/v1/prices', ['currency' => $settings['currency'], 'unit_amount' => $amount, 'recurring[interval]' => $interval, 'product' => $product->json('id')])->throw();

        return Http::withToken($settings['secret_key'])->asForm()->post('https://api.stripe.com/v1/subscription_items/'.$itemId, ['price' => $price->json('id'), 'proration_behavior' => 'create_prorations'])->throw()->json();
    }

    public function setCancelAtPeriodEnd(Subscription $subscription, bool $cancel): void
    {
        $settings = $this->credentials();
        if (! $settings['enabled'] || ! $settings['secret_key'] || $subscription->provider !== 'stripe' || ! $subscription->provider_subscription_id) {
            throw new RuntimeException('A Stripe-managed subscription and configured Stripe credentials are required.');
        }

        Http::withToken($settings['secret_key'])->asForm()->post('https://api.stripe.com/v1/subscriptions/'.$subscription->provider_subscription_id, ['cancel_at_period_end' => $cancel ? 'true' : 'false'])->throw();
    }

    public function verifySignature(string $payload, string $signature): array
    {
        $secret = $this->credentials()['webhook_secret'];
        if (! $secret) {
            throw new RuntimeException('Stripe webhook signing secret is not configured.');
        }
        $timestamp = 0;
        $signatures = [];
        foreach (explode(',', $signature) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, null);
            if ($key === 't') {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && is_string($value) && $value !== '') {
                $signatures[] = $value;
            }
        }
        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        $validSignature = collect($signatures)->contains(fn (string $candidate): bool => hash_equals($expected, $candidate));
        if (! $timestamp || abs(now()->timestamp - $timestamp) > 300 || ! $validSignature) {
            throw new RuntimeException('Invalid Stripe webhook signature.');
        }

        return json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
    }

    private function decrypt(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function credentials(): array
    {
        $values = SiteSetting::whereIn('key', ['stripe_enabled', 'stripe_secret_key', 'stripe_webhook_secret', 'stripe_currency'])->pluck('value', 'key');

        return [
            'enabled' => ($values->get('stripe_enabled') ?? (config('services.stripe.enabled') ? '1' : '0')) === '1',
            'secret_key' => $this->decrypt($values->get('stripe_secret_key')) ?: (string) config('services.stripe.secret_key', ''),
            'webhook_secret' => $this->decrypt($values->get('stripe_webhook_secret')) ?: (string) config('services.stripe.webhook_secret', ''),
            'currency' => strtolower($values->get('stripe_currency') ?: config('services.stripe.currency', 'usd')),
        ];
    }
}
