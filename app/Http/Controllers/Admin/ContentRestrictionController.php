<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentRestrictionSetting;
use App\Models\RestrictedDomain;
use App\Models\RestrictedKeyword;
use App\Models\RestrictedVideoUrl;
use App\Models\RestrictionActivityLog;
use App\Services\ContentRestrictionService;
use App\Services\PlatformSpreadsheetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContentRestrictionController extends Controller
{
    public function index(Request $request): View
    {
        $search = Str::of($request->string('q')->trim())->limit(100)->toString();
        $settings = ContentRestrictionSetting::query()->firstOrCreate(['id' => 1]);
        $domains = RestrictedDomain::query()->when($search, fn ($query) => $query->where(fn ($inner) => $inner->where('name', 'like', "%{$search}%")->orWhere('domain', 'like', "%{$search}%")))->latest()->paginate(10, ['*'], 'domains_page')->withQueryString();
        $urls = RestrictedVideoUrl::query()->when($search, fn ($query) => $query->where('url', 'like', "%{$search}%")->orWhere('video_identifier', 'like', "%{$search}%"))->latest()->paginate(10, ['*'], 'urls_page')->withQueryString();
        $keywords = RestrictedKeyword::query()->when($search, fn ($query) => $query->where('keyword', 'like', "%{$search}%"))->latest()->paginate(10, ['*'], 'keywords_page')->withQueryString();
        $logs = RestrictionActivityLog::query()->latest()->paginate(10, ['*'], 'logs_page')->withQueryString();

        return view('admin.settings.restrictions', compact('settings', 'domains', 'urls', 'keywords', 'logs', 'search'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'activity_period_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'unclassifiable_policy' => ['required', Rule::in(['allow', 'block'])],
            'moderation_provider' => ['nullable', 'string', 'max:100'],
        ]);
        foreach (['enabled', 'block_adult', 'block_explicit', 'block_age_restricted', 'block_private', 'block_prohibited_websites', 'block_prohibited_urls', 'block_unsupported', 'block_keywords', 'block_drm', 'block_live_streams', 'block_playlists'] as $key) {
            $data[$key] = $request->boolean($key);
        }
        ContentRestrictionSetting::query()->firstOrCreate(['id' => 1])->update($data);

        return back()->with('notice', 'Content restriction settings saved.');
    }

    public function storeDomain(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'domain' => ['required', 'string', 'max:255'], 'reason' => ['nullable', 'string', 'max:255'], 'category' => ['nullable', 'string', 'max:80'], 'expires_at' => ['nullable', 'date']]);
        $domain = $this->normalizeDomain($data['domain']);
        validator(['domain' => $domain], ['domain' => ['required', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', 'unique:restricted_domains,domain']])->validate();
        RestrictedDomain::create(['name' => $data['name'], 'domain' => $domain, 'reason' => $data['reason'] ?? null, 'category' => $request->string('category')->trim()->toString() ?: null, 'include_subdomains' => $request->boolean('include_subdomains'), 'permanent' => $request->boolean('permanent'), 'expires_at' => $request->date('expires_at'), 'notes' => $request->string('notes')->trim()->toString() ?: null, 'is_enabled' => $request->boolean('is_enabled'), 'created_by' => $request->user('admin')->id]);

        return back()->with('notice', 'Restricted website added.');
    }

    public function updateDomain(Request $request, RestrictedDomain $domain): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'domain' => ['required', 'string', 'max:255'], 'reason' => ['nullable', 'string', 'max:255'], 'category' => ['nullable', 'string', 'max:80'], 'expires_at' => ['nullable', 'date']]);
        $normalized = $this->normalizeDomain($data['domain']);
        validator(['domain' => $normalized], ['domain' => ['required', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', Rule::unique('restricted_domains', 'domain')->ignore($domain->id)]])->validate();
        $domain->update(['name' => $data['name'], 'domain' => $normalized, 'reason' => $data['reason'] ?? null, 'category' => $data['category'] ?? null, 'include_subdomains' => $request->boolean('include_subdomains'), 'permanent' => $request->boolean('permanent'), 'expires_at' => $data['expires_at'] ?? null, 'notes' => $request->string('notes')->trim()->toString() ?: null, 'is_enabled' => $request->boolean('is_enabled')]);

        return back()->with('notice', 'Restricted website updated.');
    }

    public function toggleDomain(RestrictedDomain $domain): RedirectResponse
    {
        $domain->update(['is_enabled' => ! $domain->is_enabled]);

        return back()->with('notice', 'Website restriction availability updated.');
    }

    public function destroyDomain(RestrictedDomain $domain): RedirectResponse
    {
        $domain->delete();

        return back()->with('notice', 'Website restriction removed.');
    }

    public function bulkImport(Request $request, PlatformSpreadsheetService $spreadsheet): RedirectResponse
    {
        $data = $request->validate(['domains' => ['nullable', 'string', 'max:10000'], 'domain_file' => ['nullable', 'file', 'max:5120', 'mimes:csv,txt,xlsx']]);
        $candidates = preg_split('/\R+/', (string) ($data['domains'] ?? '')) ?: [];
        if ($request->hasFile('domain_file')) {
            $parsed = $spreadsheet->read($request->file('domain_file'));
            $candidates = array_merge($candidates, array_map(fn (array $row): string => (string) ($row['domain'] ?? ''), $parsed['rows']));
        }
        $created = 0;
        foreach ($candidates as $candidate) {
            $domain = $this->normalizeDomain(trim($candidate));
            if ($domain === '' || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', $domain)) {
                continue;
            }
            $result = RestrictedDomain::query()->firstOrCreate(['domain' => $domain], ['name' => $domain, 'category' => 'banned_platform', 'include_subdomains' => true, 'permanent' => true, 'is_enabled' => true, 'created_by' => $request->user('admin')->id]);
            $created += (int) $result->wasRecentlyCreated;
        }

        return back()->with('notice', "{$created} restricted websites imported.");
    }

    public function exportDomains(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['name', 'domain', 'category', 'reason', 'include_subdomains', 'permanent', 'expires_at', 'enabled', 'notes']);
            RestrictedDomain::query()->orderBy('domain')->cursor()->each(function (RestrictedDomain $domain) use ($handle): void {
                $reason = (string) $domain->reason;
                fputcsv($handle, [$domain->name, $domain->domain, $domain->category, preg_match('/^[=+\-@]/', $reason) ? "'".$reason : $reason, $domain->include_subdomains ? 1 : 0, $domain->permanent ? 1 : 0, $domain->expires_at?->toIso8601String(), $domain->is_enabled ? 1 : 0, $domain->notes]);
            });
            fclose($handle);
        }, 'banned-platforms.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function bulkToggle(Request $request): RedirectResponse
    {
        $data = $request->validate(['resource' => ['required', Rule::in(['domains', 'urls', 'keywords'])], 'enabled' => ['required', 'boolean']]);
        match ($data['resource']) {
            'domains' => RestrictedDomain::query()->update(['is_enabled' => $data['enabled']]),
            'urls' => RestrictedVideoUrl::query()->update(['is_enabled' => $data['enabled']]),
            'keywords' => RestrictedKeyword::query()->update(['is_enabled' => $data['enabled']]),
        };

        return back()->with('notice', ucfirst($data['resource']).' restrictions updated.');
    }

    public function storeUrl(Request $request, ContentRestrictionService $restrictions): RedirectResponse
    {
        $data = $request->validate(['url' => ['required', 'url', 'max:2048'], 'source_platform' => ['nullable', 'string', 'max:100'], 'video_identifier' => ['nullable', 'string', 'max:255'], 'reason' => ['nullable', 'string', 'max:255']]);
        $normalized = $restrictions->normalizeUrl($data['url']);
        validator(['normalized_url' => $normalized], ['normalized_url' => ['required', 'max:700', 'unique:restricted_video_urls,normalized_url']])->validate();
        RestrictedVideoUrl::create(['url' => $data['url'], 'normalized_url' => $normalized, 'source_platform' => $data['source_platform'] ?? null, 'video_identifier' => $data['video_identifier'] ?? $this->identifier($data['url']), 'reason' => $data['reason'] ?? null, 'is_enabled' => $request->boolean('is_enabled'), 'created_by' => $request->user('admin')->id]);

        return back()->with('notice', 'Restricted video URL added.');
    }

    public function updateUrl(Request $request, RestrictedVideoUrl $url, ContentRestrictionService $restrictions): RedirectResponse
    {
        $data = $request->validate(['url' => ['required', 'url', 'max:2048'], 'source_platform' => ['nullable', 'string', 'max:100'], 'video_identifier' => ['nullable', 'string', 'max:255'], 'reason' => ['nullable', 'string', 'max:255']]);
        $normalized = $restrictions->normalizeUrl($data['url']);
        validator(['normalized_url' => $normalized], ['normalized_url' => ['required', 'max:700', Rule::unique('restricted_video_urls', 'normalized_url')->ignore($url->id)]])->validate();
        $url->update(['url' => $data['url'], 'normalized_url' => $normalized, 'source_platform' => $data['source_platform'] ?? null, 'video_identifier' => $data['video_identifier'] ?? $this->identifier($data['url']), 'reason' => $data['reason'] ?? null, 'is_enabled' => $request->boolean('is_enabled')]);

        return back()->with('notice', 'Restricted video URL updated.');
    }

    public function toggleUrl(RestrictedVideoUrl $url): RedirectResponse
    {
        $url->update(['is_enabled' => ! $url->is_enabled]);

        return back()->with('notice', 'Video URL restriction availability updated.');
    }

    public function destroyUrl(RestrictedVideoUrl $url): RedirectResponse
    {
        $url->delete();

        return back()->with('notice', 'Video URL restriction removed.');
    }

    public function storeKeyword(Request $request): RedirectResponse
    {
        $data = $request->validate(['keyword' => ['required', 'string', 'max:120'], 'match_type' => ['required', Rule::in(['exact', 'partial'])], 'reason' => ['nullable', 'string', 'max:255']]);
        RestrictedKeyword::create(['keyword' => Str::lower(trim($data['keyword'])), 'match_type' => $data['match_type'], 'reason' => $data['reason'] ?? null, 'is_enabled' => $request->boolean('is_enabled'), 'created_by' => $request->user('admin')->id]);

        return back()->with('notice', 'Restricted keyword added.');
    }

    public function updateKeyword(Request $request, RestrictedKeyword $keyword): RedirectResponse
    {
        $data = $request->validate(['keyword' => ['required', 'string', 'max:120'], 'match_type' => ['required', Rule::in(['exact', 'partial'])], 'reason' => ['nullable', 'string', 'max:255']]);
        $keyword->update(['keyword' => Str::lower(trim($data['keyword'])), 'match_type' => $data['match_type'], 'reason' => $data['reason'] ?? null, 'is_enabled' => $request->boolean('is_enabled')]);

        return back()->with('notice', 'Restricted keyword updated.');
    }

    public function toggleKeyword(RestrictedKeyword $keyword): RedirectResponse
    {
        $keyword->update(['is_enabled' => ! $keyword->is_enabled]);

        return back()->with('notice', 'Keyword restriction availability updated.');
    }

    public function destroyKeyword(RestrictedKeyword $keyword): RedirectResponse
    {
        $keyword->delete();

        return back()->with('notice', 'Restricted keyword removed.');
    }

    public function exportLogs()
    {
        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Host', 'URL', 'Restriction type', 'Reason', 'User ID', 'Date']);
            RestrictionActivityLog::query()->latest()->lazyById(500)->each(fn (RestrictionActivityLog $log) => fputcsv($handle, [$log->requested_host, $log->requested_url, $log->restriction_type, $log->reason, $log->user_id, $log->created_at?->toIso8601String()]));
            fclose($handle);
        }, 'restriction-activity.csv', ['Content-Type' => 'text/csv']);
    }

    private function normalizeDomain(string $value): string
    {
        $value = trim(Str::lower($value));
        if (! Str::startsWith($value, ['http://', 'https://'])) {
            $value = 'https://'.$value;
        }

        return Str::replaceStart('www.', '', Str::lower((string) parse_url($value, PHP_URL_HOST)));
    }

    private function identifier(string $url): ?string
    {
        $parts = parse_url($url) ?: [];
        parse_str((string) ($parts['query'] ?? ''), $query);

        return isset($query['v']) ? (string) $query['v'] : (trim((string) ($parts['path'] ?? ''), '/') ?: null);
    }
}
