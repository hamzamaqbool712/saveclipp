<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\AdminNotification;
use App\Models\Advertisement;
use App\Models\ContactMessage;
use App\Models\DownloadJob;
use App\Models\NewsletterSubscriber;
use App\Models\Payment;
use App\Models\SiteSetting;
use App\Models\SupportedSite;
use App\Models\User;
use App\Models\WebsiteAnalytic;
use App\Services\AdvertisementService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OperationsController extends Controller
{
    public function analytics(Request $request): View
    {
        $range = $request->string('range', '30d')->toString();
        $now = CarbonImmutable::now();
        [$from, $to] = match ($range) {
            'today' => [$now->startOfDay(), $now->endOfDay()],
            'yesterday' => [$now->subDay()->startOfDay(), $now->subDay()->endOfDay()],
            '7d' => [$now->startOfDay()->subDays(6), $now->endOfDay()],
            '90d' => [$now->startOfDay()->subDays(89), $now->endOfDay()],
            'this_month' => [$now->startOfMonth(), $now->endOfDay()],
            'last_month' => [$now->subMonth()->startOfMonth(), $now->subMonth()->endOfMonth()],
            default => [$now->startOfDay()->subDays(29), $now->endOfDay()],
        };
        if ($range === 'custom' && $request->filled(['from', 'to'])) {
            try {
                $from = CarbonImmutable::parse($request->string('from')->toString())->startOfDay();
                $to = CarbonImmutable::parse($request->string('to')->toString())->endOfDay();
            } catch (\Throwable) {
                $range = '30d';
            }
        }
        $jobs = DownloadJob::query()->whereBetween('created_at', [$from, $to]);
        $statusCounts = (clone $jobs)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')->map(fn ($value): int => (int) $value);
        $totalJobs = (int) $statusCounts->sum();
        $activityRows = (clone $jobs)->select(DB::raw('DATE(created_at) as day'), 'status', DB::raw('COUNT(*) as total'))->groupBy('day', 'status')->get();
        $activity = collect();
        for ($date = $from->startOfDay(); $date <= $to->startOfDay(); $date = $date->addDay()) {
            $day = $date->toDateString();
            $rows = $activityRows->where('day', $day);
            $activity->push(['label' => $date->format($from->diffInDays($to) > 31 ? 'M j' : 'M d'), 'total' => (int) $rows->sum('total'), 'completed' => (int) $rows->where('status', 'completed')->sum('total'), 'failed' => (int) $rows->where('status', 'failed')->sum('total')]);
        }
        $platforms = (clone $jobs)->whereNotNull('source_platform')->select('source_platform', DB::raw('COUNT(*) as total'))->groupBy('source_platform')->orderByDesc('total')->limit(8)->get();
        $sites = SupportedSite::query()->get()->keyBy(fn (SupportedSite $site): string => strtolower($site->name));
        $platforms->each(function ($platform) use ($sites): void {
            $platform->logoSite = $sites->get(strtolower((string) $platform->source_platform));
        });
        $revenueRows = Payment::query()->whereIn('status', ['paid', 'succeeded', 'complete', 'completed'])->whereBetween('paid_at', [$from, $to])->select('currency', DB::raw('SUM(amount) as total'))->groupBy('currency')->get();
        $revenue = $revenueRows->count() === 1 ? (float) $revenueRows->first()->total : null;
        $revenueCurrency = $revenueRows->count() === 1 ? strtoupper((string) $revenueRows->first()->currency) : null;
        if (Schema::hasTable('website_analytics')) {
            $traffic = WebsiteAnalytic::query()->whereBetween('occurred_at', [$from, $to]);
            $trafficImpressions = (int) (clone $traffic)->count();
            $trafficVisitors = (int) (clone $traffic)->distinct('visitor_hash')->count('visitor_hash');
            $trafficActivity = (clone $traffic)->select(DB::raw('DATE(occurred_at) as day'), DB::raw('COUNT(*) as impressions'), DB::raw('COUNT(DISTINCT visitor_hash) as visitors'))->groupBy('day')->orderBy('day')->get();
            $trafficCountries = (clone $traffic)->select('country_code', DB::raw('COUNT(DISTINCT visitor_hash) as visitors'))->groupBy('country_code')->orderByDesc('visitors')->limit(12)->get();
        } else {
            $trafficImpressions = 0;
            $trafficVisitors = 0;
            $trafficActivity = collect();
            $trafficCountries = collect();
        }
        $details = (clone $jobs)->whereNotNull('source_platform')->select(DB::raw('DATE(created_at) as day'), 'source_platform', DB::raw('COUNT(*) as total'), DB::raw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed"), DB::raw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed"), DB::raw("SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) as expired"))->groupBy('day', 'source_platform')->orderByDesc('day')->orderByDesc('total')->limit(500)->get();
        $perPage = in_array($request->integer('per_page', 10), [10, 25, 50], true) ? $request->integer('per_page', 10) : 10;
        $page = $request->integer('page', 1);
        $reportDetails = new LengthAwarePaginator($details->forPage($page, $perPage)->values(), $details->count(), $perPage, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('admin.operations.analytics', compact('range', 'from', 'to', 'statusCounts', 'totalJobs', 'activity', 'platforms', 'revenue', 'revenueCurrency', 'revenueRows', 'reportDetails', 'trafficImpressions', 'trafficVisitors', 'trafficActivity', 'trafficCountries'));
    }

    public function exportAnalytics(Request $request): StreamedResponse
    {
        $range = $request->string('range', '30d')->toString();
        $to = CarbonImmutable::now()->endOfDay();
        $from = match ($range) {
            'today' => $to->startOfDay(),
            'yesterday' => $to->subDay()->startOfDay(),
            '7d' => $to->startOfDay()->subDays(6),
            '90d' => $to->startOfDay()->subDays(89),
            'this_month' => $to->startOfMonth(),
            'last_month' => $to->subMonth()->startOfMonth(),
            default => $to->startOfDay()->subDays(29),
        };

        return response()->streamDownload(function () use ($from, $to): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Date', 'Platform', 'Status', 'Title']);
            DownloadJob::query()->whereBetween('created_at', [$from, $to])->orderBy('created_at')->lazyById(500)->each(fn (DownloadJob $job) => fputcsv($handle, [$job->created_at?->toDateString(), $job->source_platform, $job->status, $job->title]));
            fclose($handle);
        }, 'saveclipp-analytics.csv', ['Content-Type' => 'text/csv']);
    }

    public function advertisements(Request $request): View
    {
        $search = $request->string('search')->trim()->toString();
        $provider = $request->string('provider')->toString();
        $placement = $request->string('placement')->toString();
        $status = $request->string('status')->toString();
        $perPage = in_array($request->integer('per_page', 10), [10, 25, 50], true) ? $request->integer('per_page', 10) : 10;
        $advertisements = Advertisement::query()
            ->when($search, fn ($query) => $query->where(fn ($inner) => $inner->where('name', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%")))
            ->when(in_array($provider, ['dummy', 'custom', 'adsense'], true), fn ($query) => $query->where('provider', $provider))
            ->when(array_key_exists($placement, AdvertisementService::PLACEMENTS), fn ($query) => $query->where('placement', $placement))
            ->when(in_array($status, ['enabled', 'disabled'], true), fn ($query) => $query->where('is_enabled', $status === 'enabled'))
            ->orderBy('display_order')->orderByDesc('id')->paginate($perPage)->withQueryString();

        return view('admin.operations.ads', [
            'advertisements' => $advertisements,
            'adMode' => app(AdvertisementService::class)->mode(),
            'adSettings' => app(AdvertisementService::class)->settings(),
            'placementOptions' => AdvertisementService::PLACEMENTS,
            'sizeOptions' => AdvertisementService::SIZES,
            'filters' => compact('search', 'provider', 'placement', 'status', 'perPage'),
            'adMode' => app(AdvertisementService::class)->mode(),
            'adSettings' => app(AdvertisementService::class)->settings(),
            'placementOptions' => AdvertisementService::PLACEMENTS,
            'sizeOptions' => AdvertisementService::SIZES,
        ]);
    }

    public function updateAdvertisementSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ads_mode' => ['nullable', 'in:disabled,dummy,live'],
            'ads_enabled' => ['sometimes', 'boolean'],
            'dummy_ads_enabled' => ['sometimes', 'boolean'],
            'live_ads_enabled' => ['sometimes', 'boolean'],
        ]);
        if ($request->filled('ads_mode')) {
            $mode = $data['ads_mode'];
            $data['ads_enabled'] = $mode !== 'disabled';
            $data['dummy_ads_enabled'] = $mode === 'dummy';
            $data['live_ads_enabled'] = $mode === 'live';
        }
        if (! $request->filled('ads_mode')) {
            $data['ads_enabled'] = $request->boolean('ads_enabled');
            $data['dummy_ads_enabled'] = $request->boolean('dummy_ads_enabled');
            $data['live_ads_enabled'] = $request->boolean('live_ads_enabled');
        }
        $mode = match (true) {
            ! $data['ads_enabled'] => 'disabled',
            $data['dummy_ads_enabled'] && $data['live_ads_enabled'] => 'mixed',
            $data['dummy_ads_enabled'] => 'dummy',
            default => 'live',
        };
        foreach (['ads_enabled', 'dummy_ads_enabled', 'live_ads_enabled'] as $key) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => $data[$key] ? '1' : '0', 'type' => 'boolean', 'is_public' => false]);
        }
        SiteSetting::updateOrCreate(['key' => 'ads_mode'], ['value' => $mode, 'type' => 'string', 'is_public' => false]);

        return back()->with('notice', 'Advertisement mode updated.');
    }

    public function enableDummyAdvertisements(): RedirectResponse
    {
        $this->seedDummyAdvertisements();

        SiteSetting::updateOrCreate(['key' => 'ads_enabled'], ['value' => '1', 'type' => 'boolean', 'is_public' => false]);
        SiteSetting::updateOrCreate(['key' => 'dummy_ads_enabled'], ['value' => '1', 'type' => 'boolean', 'is_public' => false]);
        SiteSetting::updateOrCreate(['key' => 'live_ads_enabled'], ['value' => '0', 'type' => 'boolean', 'is_public' => false]);
        $this->syncAdvertisementMode();

        return back()->with('notice', 'Dummy advertisements enabled across configured placements.');
    }

    public function disableDummyAdvertisements(): RedirectResponse
    {
        Advertisement::query()->where('provider', 'dummy')->update(['is_enabled' => false]);
        SiteSetting::updateOrCreate(['key' => 'dummy_ads_enabled'], ['value' => '0', 'type' => 'boolean', 'is_public' => false]);
        SiteSetting::updateOrCreate(['key' => 'ads_enabled'], ['value' => '0', 'type' => 'boolean', 'is_public' => false]);
        $this->syncAdvertisementMode();

        return back()->with('notice', 'Dummy advertisements disabled.');
    }

    public function resetDummyAdvertisements(): RedirectResponse
    {
        $this->seedDummyAdvertisements();
        SiteSetting::updateOrCreate(['key' => 'ads_enabled'], ['value' => '1', 'type' => 'boolean', 'is_public' => false]);
        SiteSetting::updateOrCreate(['key' => 'dummy_ads_enabled'], ['value' => '1', 'type' => 'boolean', 'is_public' => false]);
        SiteSetting::updateOrCreate(['key' => 'live_ads_enabled'], ['value' => '0', 'type' => 'boolean', 'is_public' => false]);
        $this->syncAdvertisementMode();

        return back()->with('notice', 'Default dummy placements restored and enabled.');
    }

    public function storeAdvertisement(Request $request): RedirectResponse
    {
        Advertisement::create($this->advertisementData($request));

        return back()->with('notice', 'Advertisement saved.');
    }

    public function updateAdvertisement(Request $request, Advertisement $advertisement): RedirectResponse
    {
        $advertisement->update($this->advertisementData($request));

        return back()->with('notice', 'Advertisement updated.');
    }

    public function toggleAdvertisement(Advertisement $advertisement): RedirectResponse
    {
        $advertisement->update(['is_enabled' => ! $advertisement->is_enabled]);

        return back()->with('notice', 'Advertisement availability updated.');
    }

    public function destroyAdvertisement(Advertisement $advertisement): RedirectResponse
    {
        $advertisement->delete();

        return back()->with('notice', 'Advertisement removed.');
    }

    public function messages(): View
    {
        return view('admin.operations.messages', ['messages' => ContactMessage::latest()->paginate(15)]);
    }

    public function updateMessage(Request $request, ContactMessage $message): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', 'in:new,read,resolved']])['status'];
        $message->update(['status' => $status, 'read_at' => $status === 'new' ? null : ($message->read_at ?: now()), 'resolved_at' => $status === 'resolved' ? now() : null]);

        return back()->with('notice', 'Message status updated.');
    }

    public function newsletter(): View
    {
        return view('admin.operations.newsletter', ['subscribers' => NewsletterSubscriber::latest('subscribed_at')->paginate(20)]);
    }

    public function exportNewsletter(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Email', 'Status', 'Subscribed At']);
            NewsletterSubscriber::query()->lazyById(500)->each(fn (NewsletterSubscriber $subscriber) => fputcsv($handle, [$subscriber->email, $subscriber->status, $subscriber->subscribed_at?->toIso8601String()]));
            fclose($handle);
        }, 'viddownloader-newsletter.csv', ['Content-Type' => 'text/csv']);
    }

    public function subscribeNewsletter(NewsletterSubscriber $subscriber): RedirectResponse
    {
        $subscriber->update(['status' => 'active', 'subscribed_at' => now(), 'unsubscribed_at' => null]);

        return back()->with('notice', 'Newsletter subscription restored.');
    }

    public function unsubscribeNewsletter(NewsletterSubscriber $subscriber): RedirectResponse
    {
        $subscriber->update(['status' => 'unsubscribed', 'unsubscribed_at' => now()]);

        return back()->with('notice', 'Newsletter subscription removed.');
    }

    private function syncAdvertisementMode(): void
    {
        $settings = app(AdvertisementService::class)->settings();
        $mode = match (true) {
            ! $settings['enabled'] => 'disabled',
            $settings['dummy'] && $settings['live'] => 'mixed',
            $settings['dummy'] => 'dummy',
            $settings['live'] => 'live',
            default => 'disabled',
        };

        SiteSetting::updateOrCreate(['key' => 'ads_mode'], ['value' => $mode, 'type' => 'string', 'is_public' => false]);
    }

    public function notifications(): View
    {
        return view('admin.operations.notifications', ['notifications' => AdminNotification::where('user_id', auth('admin')->id())->latest()->paginate(20)]);
    }

    public function markNotificationRead(AdminNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === auth('admin')->id(), 404);
        $notification->update(['read_at' => now()]);

        return back();
    }

    public function markAllNotificationsRead(): RedirectResponse
    {
        AdminNotification::where('user_id', auth('admin')->id())->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('notice', 'All notifications marked as read.');
    }

    public function staff(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $role = $request->string('role')->toString();
        $status = $request->string('status')->toString();
        $roles = array_keys(config('admin.roles', []));

        $staff = User::query()
            ->where('is_admin', true)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->when(in_array($role, $roles, true), fn ($query) => $query->where('admin_role', $role))
            ->when(in_array($status, ['active', 'suspended'], true), fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.operations.staff', compact('staff', 'roles', 'search', 'role', 'status'));
    }

    public function storeStaff(Request $request): RedirectResponse
    {
        $roles = array_keys(config('admin.roles', []));
        if (auth('admin')->user()->admin_role !== 'super_admin') {
            $roles = array_values(array_diff($roles, ['super_admin']));
        }
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:255', 'unique:users,email'], 'password' => ['required', 'confirmed', 'min:8'], 'admin_role' => ['required', 'in:'.implode(',', $roles)], 'status' => ['required', 'in:active,suspended']]);
        User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($data['password']), 'is_admin' => true, 'admin_role' => $data['admin_role'], 'status' => $data['status'], 'email_verified_at' => now()]);

        return back()->with('notice', 'Staff member created.');
    }

    public function updateStaff(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->is_admin, 404);
        $roles = array_keys(config('admin.roles', []));
        if (auth('admin')->user()->admin_role !== 'super_admin') {
            $roles = array_values(array_diff($roles, ['super_admin']));
            abort_if($user->admin_role === 'super_admin', 403);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'admin_role' => ['required', 'in:'.implode(',', $roles)],
            'status' => ['required', 'in:active,suspended'],
        ]);
        $isRemovingLastActiveSuperAdmin = $user->admin_role === 'super_admin'
            && $user->status === 'active'
            && ($data['admin_role'] !== 'super_admin' || $data['status'] !== 'active')
            && User::where('is_admin', true)->where('admin_role', 'super_admin')->where('status', 'active')->count() <= 1;
        abort_if($isRemovingLastActiveSuperAdmin, 422, 'The last active super administrator cannot be suspended or demoted.');
        $user->update($data);

        return back()->with('notice', 'Staff access updated.');
    }

    public function resetStaffPassword(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->is_admin, 404);
        abort_if($user->admin_role === 'super_admin' && auth('admin')->user()->admin_role !== 'super_admin', 403);
        $data = $request->validate(['password' => ['required', 'confirmed', 'min:8']]);
        $user->update(['password' => Hash::make($data['password'])]);

        return back()->with('notice', 'Staff password reset.');
    }

    public function destroyStaff(User $user): RedirectResponse
    {
        abort_unless($user->is_admin, 404);
        abort_if($user->id === auth('admin')->id() || $user->admin_role === 'super_admin', 403);
        $user->delete();

        return back()->with('notice', 'Staff member removed.');
    }

    public function activity(): View
    {
        return view('admin.operations.activity', ['activity' => AdminActivityLog::with('admin:id,name,email')->latest()->paginate(25)->withQueryString()]);
    }

    private function advertisementData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'placement' => ['required', 'in:'.implode(',', array_keys(AdvertisementService::PLACEMENTS))],
            'provider' => ['required', 'in:dummy,custom,adsense'],
            'target_pages' => ['nullable', 'array'],
            'target_pages.*' => ['string', 'max:80'],
            'position' => ['required', 'in:header,top,sidebar,between,below,above,footer'],
            'device_visibility' => ['required', 'in:all,desktop,mobile'],
            'size' => ['required', 'in:'.implode(',', array_keys(AdvertisementService::SIZES))],
            'title' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'advertisement_image' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:4096'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'code' => ['nullable', 'string', 'max:20000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);
        $data['is_enabled'] = $request->boolean('is_enabled');
        $data['desktop_enabled'] = $request->boolean('desktop_enabled');
        $data['tablet_enabled'] = $request->boolean('tablet_enabled');
        $data['mobile_enabled'] = $request->boolean('mobile_enabled');
        $data['display_order'] = (int) ($data['display_order'] ?? 0);
        if ($request->hasFile('advertisement_image')) {
            $path = $request->file('advertisement_image')->store('advertisements', 'public');
            $data['image_url'] = Storage::disk('public')->url($path);
        }
        unset($data['advertisement_image']);

        return $data;
    }

    private function seedDummyAdvertisements(): void
    {
        foreach (app(AdvertisementService::class)->dummyDefaults() as $default) {
            Advertisement::updateOrCreate(
                ['name' => $default['name']],
                array_merge($default, [
                    'provider' => 'dummy',
                    'position' => 'between',
                    'device_visibility' => 'all',
                    'desktop_enabled' => true,
                    'tablet_enabled' => true,
                    'mobile_enabled' => true,
                    'is_enabled' => true,
                    'code' => null,
                ]),
            );
        }
    }
}
