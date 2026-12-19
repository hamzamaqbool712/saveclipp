<?php

namespace App\Http\Middleware;

use App\Models\WebsiteAnalytic;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RecordWebsiteAnalytics
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (Schema::hasTable('website_analytics') && $request->isMethod('GET') && $response->isSuccessful() && ! $request->expectsJson() && ! $request->is('admin*') && ! $request->is('storage/*') && ! $request->is('build/*')) {
            WebsiteAnalytic::query()->create([
                'occurred_at' => now(),
                'visitor_hash' => hash('sha256', $request->ip().'|'.$request->userAgent().'|'.now()->toDateString()),
                'country_code' => $this->countryCode($request),
                'path' => Str::limit('/'.$request->path(), 255, ''),
                'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            ]);
        }

        return $response;
    }

    private function countryCode(Request $request): string
    {
        $country = strtoupper(trim((string) $request->header('CF-IPCountry', 'ZZ')));

        return preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : 'ZZ';
    }
}
