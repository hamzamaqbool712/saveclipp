<?php

namespace App\Http\Controllers;

use App\Services\CurrencyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PreferenceController extends Controller
{
    public function locale(Request $request, string $locale): RedirectResponse
    {
        abort_unless(array_key_exists($locale, config('locales.available', [])), 404);
        $request->session()->put('locale', $locale);

        return back()->withCookie(cookie('saveclipp_locale', $locale, 60 * 24 * 365));
    }

    public function currency(Request $request, string $currency, CurrencyService $currencies): RedirectResponse
    {
        $currencies->set($currency);

        return back()->withCookie(cookie('saveclipp_currency', strtoupper($currency), 60 * 24 * 365));
    }
}
