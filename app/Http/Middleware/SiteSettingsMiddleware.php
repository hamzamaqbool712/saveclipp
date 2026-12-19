<?php

namespace App\Http\Middleware;

use App\Models\SiteSetting;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class SiteSettingsMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Schema::hasTable('site_settings')) {
            return $next($request);
        }

        $settings = SiteSetting::query()->whereIn('key', [
            'maintenance_mode', 'maintenance_heading', 'maintenance_message', 'maintenance_allowed_ips',
            'maintenance_completion_at', 'maintenance_timezone', 'maintenance_auto_reopen', 'maintenance_retry_after',
            'maintenance_support_email', 'maintenance_countdown_enabled', 'maintenance_social_links', 'maintenance_footer_enabled',
            'maintenance_background_color', 'maintenance_accent_color', 'maintenance_background_image_url', 'maintenance_logo_url', 'maintenance_icon',
            'force_https', 'security_headers_enabled', 'website_name', 'website_logo_url', 'contact_email',
        ])->pluck('value', 'key');

        if (($settings['force_https'] ?? '0') === '1' && ! $request->isSecure() && app()->environment('production')) {
            return redirect()->secure($request->path(), $request->query());
        }

        $maintenanceActive = ($settings['maintenance_mode'] ?? '0') === '1';
        $completionAt = $this->completionAt($settings);
        if ($maintenanceActive && ($settings['maintenance_auto_reopen'] ?? '0') === '1' && $completionAt?->isPast()) {
            $maintenanceActive = false;
        }

        if ($maintenanceActive && ! $this->isAdministratorRequest($request) && ! $this->isIntegrationRequest($request) && ! $this->isAllowedIp($request, (string) ($settings['maintenance_allowed_ips'] ?? ''))) {
            $response = response()->view('errors.maintenance', [
                'settings' => $settings,
                'completionAt' => $completionAt,
            ], 503);
            $retryAfter = $completionAt && $completionAt->isFuture() ? max(60, $completionAt->timestamp - now()->timestamp) : (int) ($settings['maintenance_retry_after'] ?? 3600);
            $response->headers->set('Retry-After', (string) $retryAfter);
        } else {
            $response = $next($request);
        }

        if (($settings['security_headers_enabled'] ?? '1') === '1') {
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
            $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        }

        return $response;
    }

    private function isAdministratorRequest(Request $request): bool
    {
        return $request->is('admin') || $request->is('admin/*');
    }

    private function isIntegrationRequest(Request $request): bool
    {
        return $request->is('stripe/webhook') || $request->is('up') || $request->is('api/*');
    }

    /** @param Collection<string, mixed> $settings */
    private function completionAt($settings): ?CarbonImmutable
    {
        $value = (string) ($settings['maintenance_completion_at'] ?? '');
        if ($value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, (string) ($settings['maintenance_timezone'] ?? config('app.timezone')))->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    private function isAllowedIp(Request $request, string $allowedIps): bool
    {
        $clientIp = $request->ip();
        if (! $clientIp) {
            return false;
        }

        return in_array($clientIp, array_filter(array_map('trim', preg_split('/\R+/', $allowedIps) ?: [])), true);
    }
}
