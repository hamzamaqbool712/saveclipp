<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerSubscriptionService
{
    public function __construct(private readonly SubscriptionEntitlementResolver $subscriptionEntitlements) {}

    public function changePlan(User $user, Plan $plan, string $billingCycle = 'monthly', bool $complimentary = false): Subscription
    {
        $active = $this->activeSubscription($user);
        if ($active && $active->plan_id === $plan->id) {
            return $active;
        }

        $isPaid = (float) ($billingCycle === 'annual' ? $plan->annual_price : $plan->monthly_price) > 0;
        if (! $complimentary && $isPaid) {
            if (! $active || $active->provider !== 'stripe' || ! $active->provider_subscription_id) {
                throw ValidationException::withMessages(['plan' => 'Paid plan changes require an active Stripe-managed subscription.']);
            }

            app(StripeService::class)->changeSubscription($active, $plan, $billingCycle);

            return DB::transaction(function () use ($active, $plan, $billingCycle): Subscription {
                $active->update(['plan_id' => $plan->id, 'billing_cycle' => $billingCycle, 'cancel_at_period_end' => false]);

                return $active->refresh()->load('plan');
            });
        }

        return DB::transaction(function () use ($user, $plan, $billingCycle, $complimentary): Subscription {
            $active = $this->activeSubscription($user);
            if ($active && $active->plan_id === $plan->id) {
                return $active;
            }
            if ($active) {
                $active->update(['status' => 'replaced', 'cancel_at_period_end' => false]);
            }

            return $user->subscriptions()->create(['plan_id' => $plan->id, 'provider' => $complimentary ? 'complimentary' : 'internal', 'status' => 'active', 'billing_cycle' => $complimentary ? 'complimentary' : ($billingCycle ?: 'monthly'), 'current_period_start' => now(), 'current_period_end' => $complimentary ? null : now()->addMonth(), 'cancel_at_period_end' => false]);
        });
    }

    public function activateFree(User $user, Plan $plan): Subscription
    {
        if ((float) $plan->monthly_price > 0 || (float) $plan->annual_price > 0) {
            throw ValidationException::withMessages(['plan' => 'Only a free plan can be activated without payment verification.']);
        }

        $subscription = DB::transaction(function () use ($user, $plan): Subscription {
            $active = $user->subscriptions()
                ->whereIn('status', ['active', 'trialing'])
                ->where(function ($query): void {
                    $query->whereNull('current_period_end')->orWhere('current_period_end', '>', now());
                })
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($active && $active->plan_id === $plan->id) {
                return $active;
            }

            if ($active) {
                $active->update(['status' => 'replaced', 'cancel_at_period_end' => false]);
            }

            return $user->subscriptions()->create([
                'plan_id' => $plan->id,
                'provider' => 'internal',
                'status' => 'active',
                'billing_cycle' => 'lifetime',
                'current_period_start' => now(),
                'current_period_end' => null,
                'cancel_at_period_end' => false,
            ]);
        });

        app(EmailTemplateService::class)->queue('subscription_activated', $user->email, ['user_name' => $user->name, 'user_email' => $user->email, 'plan_name' => $plan->name, 'subscription_price' => '$0.00', 'dashboard_url' => route('dashboard'), 'support_email' => config('mail.from.address')], 'Subscription · activated');

        return $subscription;
    }

    public function cancelAtPeriodEnd(User $user): Subscription
    {
        $subscription = DB::transaction(function () use ($user): Subscription {
            $subscription = $this->activeSubscription($user);
            if (! $subscription) {
                throw ValidationException::withMessages(['subscription' => 'You do not have an active subscription to cancel.']);
            }

            if ($subscription->provider === 'stripe' && $subscription->provider_subscription_id) {
                app(StripeService::class)->setCancelAtPeriodEnd($subscription, true);
            }
            $subscription->update(['cancel_at_period_end' => true]);

            return $subscription->refresh();
        });

        app(EmailTemplateService::class)->queue('subscription_cancelled', $user->email, ['user_name' => $user->name, 'user_email' => $user->email, 'plan_name' => $subscription->plan->name ?? 'your plan', 'expiry_date' => $subscription->current_period_end?->toFormattedDateString() ?? 'the end of your period', 'support_email' => config('mail.from.address')], 'Subscription · cancelled');

        return $subscription;
    }

    public function reactivate(User $user): Subscription
    {
        return DB::transaction(function () use ($user): Subscription {
            $subscription = $user->subscriptions()->where('status', 'active')->latest('id')->lockForUpdate()->first();
            if (! $subscription) {
                throw ValidationException::withMessages(['subscription' => 'There is no active subscription to reactivate.']);
            }

            if ($subscription->provider === 'stripe' && $subscription->provider_subscription_id) {
                app(StripeService::class)->setCancelAtPeriodEnd($subscription, false);
            }
            $subscription->update(['cancel_at_period_end' => false]);

            return $subscription->refresh();
        });
    }

    public function activeSubscription(User $user): ?Subscription
    {
        return $this->subscriptionEntitlements->activeSubscription($user);
    }
}
