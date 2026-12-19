<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\EmailTemplateService;
use App\Services\StripePaymentFulfillmentService;
use App\Services\StripeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_valid_signature_with_multiple_v1_candidates_is_accepted(): void
    {
        Config::set('services.stripe.webhook_secret', 'whsec_test');
        $payload = json_encode(['id' => 'evt_test', 'type' => 'checkout.session.completed', 'data' => ['object' => []]], JSON_THROW_ON_ERROR);
        $timestamp = now()->timestamp;
        $valid = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        $event = app(StripeService::class)->verifySignature($payload, "t={$timestamp},v1=invalid,v1={$valid}");

        $this->assertSame('evt_test', $event['id']);
    }

    public function test_an_invalid_or_expired_signature_is_rejected(): void
    {
        Config::set('services.stripe.webhook_secret', 'whsec_test');
        $payload = json_encode(['id' => 'evt_test'], JSON_THROW_ON_ERROR);

        $this->expectException(RuntimeException::class);

        app(StripeService::class)->verifySignature($payload, 't=1,v1=invalid');
    }

    public function test_paid_checkout_session_activates_the_plan_and_creates_an_invoice_idempotently(): void
    {
        $user = User::factory()->create();
        $plan = Plan::create(['name' => 'Pro', 'slug' => 'pro-test', 'monthly_price' => 4.99, 'annual_price' => 49.90, 'is_active' => true, 'max_quality' => '4K']);
        $session = [
            'id' => 'cs_test_fulfillment',
            'payment_status' => 'paid',
            'payment_intent' => 'pi_test_fulfillment',
            'subscription' => 'sub_test_fulfillment',
            'amount_total' => 499,
            'currency' => 'usd',
            'metadata' => ['user_id' => (string) $user->id, 'plan_id' => (string) $plan->id, 'billing_cycle' => 'monthly'],
        ];

        $service = app(StripePaymentFulfillmentService::class);
        $service->fulfillCheckoutSession($session, 'evt_test_fulfillment');
        $service->fulfillCheckoutSession($session, 'evt_test_fulfillment');

        $this->assertDatabaseHas('subscriptions', ['user_id' => $user->id, 'plan_id' => $plan->id, 'provider_subscription_id' => 'sub_test_fulfillment', 'status' => 'active']);
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseHas('payments', ['user_id' => $user->id, 'provider_payment_id' => 'pi_test_fulfillment', 'status' => 'paid']);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('invoices', ['user_id' => $user->id, 'stripe_invoice_id' => 'checkout:cs_test_fulfillment', 'status' => 'paid']);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_notification_failures_do_not_turn_a_paid_checkout_into_a_failed_activation(): void
    {
        $user = User::factory()->create();
        $plan = Plan::create(['name' => 'Pro', 'slug' => 'pro-notification-test', 'monthly_price' => 4.99, 'annual_price' => 49.90, 'is_active' => true]);
        $session = [
            'id' => 'cs_test_notification_failure',
            'payment_status' => 'paid',
            'payment_intent' => 'pi_test_notification_failure',
            'subscription' => 'sub_test_notification_failure',
            'amount_total' => 499,
            'currency' => 'usd',
            'metadata' => ['user_id' => (string) $user->id, 'plan_id' => (string) $plan->id, 'billing_cycle' => 'monthly'],
        ];

        $emails = Mockery::mock(EmailTemplateService::class);
        $emails->shouldReceive('queue')->andThrow(new RuntimeException('SMTP is temporarily unavailable'));
        $this->app->instance(EmailTemplateService::class, $emails);

        $subscription = app(StripePaymentFulfillmentService::class)->fulfillCheckoutSession($session, 'evt_test_notification_failure');

        $this->assertSame('active', $subscription->status);
        $this->assertDatabaseHas('subscriptions', ['provider_subscription_id' => 'sub_test_notification_failure', 'status' => 'active']);
        $this->assertDatabaseHas('payments', ['provider_payment_id' => 'pi_test_notification_failure', 'status' => 'paid']);
    }

    public function test_paid_checkout_return_redirects_to_dashboard_and_activates_the_package(): void
    {
        $user = User::factory()->create();
        $plan = Plan::create(['name' => 'Pro', 'slug' => 'pro-return-test', 'monthly_price' => 4.99, 'annual_price' => 49.90, 'is_active' => true]);
        SiteSetting::create(['key' => 'stripe_enabled', 'value' => '1', 'type' => 'boolean']);
        SiteSetting::create(['key' => 'stripe_secret_key', 'value' => Crypt::encryptString('sk_test_return'), 'type' => 'encrypted']);

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/cs_test_return' => Http::response([
                'id' => 'cs_test_return',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_test_return',
                'subscription' => 'sub_test_return',
                'amount_total' => 499,
                'currency' => 'usd',
                'metadata' => ['user_id' => (string) $user->id, 'plan_id' => (string) $plan->id, 'billing_cycle' => 'monthly'],
            ]),
        ]);

        $response = $this->actingAs($user)->withSession(['pending_plan_slug' => $plan->slug])->get(route('subscription.checkout', [
            'stripe' => 'return',
            'session_id' => 'cs_test_return',
        ]));

        $response->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('subscriptions', ['user_id' => $user->id, 'plan_id' => $plan->id, 'provider_subscription_id' => 'sub_test_return', 'status' => 'active']);
        $response->assertSessionHas('account_notice');
    }

    public function test_checkout_success_url_preserves_stripe_session_placeholder(): void
    {
        $user = User::factory()->create();
        $plan = Plan::create(['name' => 'Pro', 'slug' => 'pro-url-test', 'monthly_price' => 4.99, 'annual_price' => 49.90, 'is_active' => true]);
        SiteSetting::create(['key' => 'stripe_enabled', 'value' => '1', 'type' => 'boolean']);
        SiteSetting::create(['key' => 'stripe_secret_key', 'value' => Crypt::encryptString('sk_test_url'), 'type' => 'encrypted']);

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response(['url' => 'https://checkout.stripe.com/c/pay/cs_test_url']),
        ]);

        app(StripeService::class)->createCheckoutSession($user, $plan, 'monthly');

        Http::assertSent(function ($request): bool {
            return str_contains((string) $request['success_url'], 'session_id={CHECKOUT_SESSION_ID}')
                && ! str_contains((string) $request['success_url'], '%7B');
        });
    }
}
