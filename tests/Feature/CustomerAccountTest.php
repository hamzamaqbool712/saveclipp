<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_registration_activates_the_selected_free_plan(): void
    {
        $this->withSession(['pending_plan_slug' => 'free'])
            ->post(route('register.store'), [
                'name' => 'Free Customer',
                'email' => 'free-customer@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])
            ->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'free-customer@example.com')->firstOrFail();
        $this->assertDatabaseHas('subscriptions', ['user_id' => $user->id, 'status' => 'active', 'provider' => 'internal']);
    }

    public function test_paid_plan_is_preserved_without_being_activated_without_payment(): void
    {
        $response = $this->withSession(['pending_plan_slug' => 'pro'])
            ->post(route('register.store'), [
                'name' => 'Paid Customer',
                'email' => 'paid-customer@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

        $response->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'paid-customer@example.com')->firstOrFail();
        $this->assertDatabaseMissing('subscriptions', ['user_id' => $user->id, 'plan_id' => Plan::where('slug', 'pro')->value('id')]);
        $this->assertSame('pro', session('pending_plan_slug'));
    }

    public function test_customer_can_only_see_and_manage_their_own_account_records(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $free = Plan::where('slug', 'free')->firstOrFail();
        $subscription = Subscription::create(['user_id' => $user->id, 'plan_id' => $free->id, 'provider' => 'internal', 'status' => 'active', 'billing_cycle' => 'lifetime', 'current_period_start' => now()]);
        Subscription::create(['user_id' => $other->id, 'plan_id' => $free->id, 'provider' => 'internal', 'status' => 'active', 'billing_cycle' => 'lifetime', 'current_period_start' => now()]);

        $this->actingAs($user)->get(route('account.subscription'))->assertOk()->assertSee($subscription->plan->name);
        $this->actingAs($user)->patch(route('subscription.cancel'))->assertRedirect();
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription->id, 'cancel_at_period_end' => true]);
        $this->assertDatabaseHas('subscriptions', ['user_id' => $other->id, 'cancel_at_period_end' => false]);
    }
}
