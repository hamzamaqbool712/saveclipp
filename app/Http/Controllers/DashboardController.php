<?php

namespace App\Http\Controllers;

use App\Services\CustomerSubscriptionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, CustomerSubscriptionService $subscriptions): View
    {
        $user = $request->user();
        $subscription = $subscriptions->activeSubscription($user);
        $downloads = $user->downloads()->latest()->limit(6)->get();
        $payments = $user->payments()->with('subscription.plan')->latest()->limit(6)->get();
        $plan = $subscription?->plan;
        $today = today();
        $downloadsToday = $user->downloads()
            ->where('created_at', '>=', $today)
            ->where('created_at', '<', $today->copy()->addDay())
            ->count();
        $remaining = $plan?->download_limit === null ? null : max(0, $plan->download_limit - $downloadsToday);

        return view('dashboard.index', compact('user', 'subscription', 'plan', 'downloads', 'payments', 'remaining'));
    }
}
