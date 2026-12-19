<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = (string) $request->session()->get('locale', $request->cookie('saveclipp_locale', config('locales.default', 'en')));
        if (! array_key_exists($locale, config('locales.available', []))) {
            $locale = (string) config('locales.default', 'en');
        }
        app()->setLocale($locale);
        $request->attributes->set('text_direction', in_array($locale, config('locales.rtl', []), true) ? 'rtl' : 'ltr');

        return $next($request);
    }
}
