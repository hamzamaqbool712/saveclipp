<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\DownloadJob;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SupportedSite;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $days = $request->integer('days', 30);
        abort_unless(in_array($days, [7, 30, 90], true), 422);
        $from = CarbonImmutable::now()->startOfDay()->subDays($days - 1);
        $previousFrom = $from->subDays($days);
        $previousTo = $from->subSecond();
        $today = CarbonImmutable::today();
        $tomorrow = $today->addDay();
        $yesterday = $today->subDay();

        $metric = fn ($query, string $column = '*') => $query->where('created_at', '>=', $from)->count($column);
        $previousMetric = fn ($query, string $column = '*') => $query->whereBetween('created_at', [$previousFrom, $previousTo])->count($column);
        $revenue = Payment::query()->whereIn('status', ['paid', 'succeeded'])->where('paid_at', '>=', $from)->sum('amount');
        $previousRevenue = Payment::query()->whereIn('status', ['paid', 'succeeded'])->whereBetween('paid_at', [$previousFrom, $previousTo])->sum('amount');

        $kpis = [
            ['label' => 'Total Users (customers only)', 'value' => User::where('is_admin', false)->count(), 'previous' => User::where('is_admin', false)->whereBetween('created_at', [$previousFrom, $previousTo])->count(), 'icon' => 'users', 'tone' => 'blue'],
            ['label' => 'Total Downloads', 'value' => DownloadJob::count(), 'previous' => DownloadJob::whereBetween('created_at', [$previousFrom, $previousTo])->count(), 'icon' => 'download', 'tone' => 'violet'],
            ['label' => 'Downloads Today', 'value' => DownloadJob::where('created_at', '>=', $today)->where('created_at', '<', $tomorrow)->count(), 'previous' => DownloadJob::where('created_at', '>=', $yesterday)->where('created_at', '<', $today)->count(), 'icon' => 'calendar-arrow-down', 'tone' => 'amber'],
            ['label' => 'Premium Subscribers', 'value' => Subscription::whereIn('status', ['active', 'trialing'])->whereHas('plan', fn ($query) => $query->where('slug', '!=', 'free'))->count(), 'previous' => 0, 'icon' => 'crown', 'tone' => 'purple'],
            ['label' => 'Total Revenue', 'value' => $revenue, 'previous' => $previousRevenue, 'icon' => 'banknote', 'tone' => 'green', 'money' => true],
            ['label' => 'Failed Downloads', 'value' => DownloadJob::where('status', 'failed')->where('created_at', '>=', $from)->count(), 'previous' => DownloadJob::where('status', 'failed')->whereBetween('created_at', [$previousFrom, $previousTo])->count(), 'icon' => 'triangle-alert', 'tone' => 'red'],
        ];

        $downloads = $this->series(DownloadJob::query(), $from, $days);
        $registrations = $this->series(User::query()->where('is_admin', false), $from, $days);
        $revenueSeries = $this->revenueSeries($from, $days);
        $platforms = DownloadJob::query()->where('created_at', '>=', $from)->whereNotNull('source_platform')->select('source_platform', DB::raw('COUNT(*) as total'))->groupBy('source_platform')->orderByDesc('total')->limit(6)->get();
        $sites = SupportedSite::query()->get()->keyBy(fn (SupportedSite $site): string => strtolower($site->domain));
        $platforms->each(function ($platform) use ($sites): void {
            $key = strtolower((string) $platform->source_platform);
            $platform->logoSite = $sites->get($key) ?: $sites->first(fn (SupportedSite $site): bool => str_contains($key, strtolower($site->name)) || str_contains(strtolower($site->name), $key));
        });

        return view('admin.dashboard', [
            'days' => $days,
            'kpis' => $kpis,
            'downloads' => $downloads,
            'registrations' => $registrations,
            'revenueSeries' => $revenueSeries,
            'platforms' => $platforms,
            'platformTotal' => max(1, (int) $platforms->sum('total')),
            'recentDownloads' => DownloadJob::with('user:id,name,email')->latest()->limit(6)->get(),
            'recentPayments' => Payment::with(['user:id,name,email', 'subscription.plan:id,name'])->latest()->limit(6)->get(),
            'activity' => AdminActivityLog::with('admin:id,name')->latest()->limit(6)->get(),
            'metric' => $metric,
            'previousMetric' => $previousMetric,
        ]);
    }

    private function series($query, CarbonImmutable $from, int $days)
    {
        $rows = $query->where('created_at', '>=', $from)->select(DB::raw('DATE(created_at) as day'), DB::raw('COUNT(*) as total'))->groupBy('day')->pluck('total', 'day');

        return collect(range(0, $days - 1))->map(fn (int $offset) => ['label' => $from->addDays($offset)->format($days > 30 ? 'M j' : 'M d'), 'value' => (int) ($rows[$from->addDays($offset)->toDateString()] ?? 0)]);
    }

    private function revenueSeries(CarbonImmutable $from, int $days)
    {
        $rows = Payment::query()->whereIn('status', ['paid', 'succeeded'])->where('paid_at', '>=', $from)->select(DB::raw('DATE(paid_at) as day'), DB::raw('SUM(amount) as total'))->groupBy('day')->pluck('total', 'day');

        return collect(range(0, $days - 1))->map(fn (int $offset) => ['label' => $from->addDays($offset)->format($days > 30 ? 'M j' : 'M d'), 'value' => (float) ($rows[$from->addDays($offset)->toDateString()] ?? 0)]);
    }
}
