<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class CurrencyService
{
    /** @var array<string, string> */
    private array $settings = [];

    /** @var array<int, array{code: string, name: string, symbol: string}>|null */
    private ?array $enabledCurrencies = null;

    /** @var array<string, float>|null */
    private ?array $rates = null;

    /** @return Collection<string, array{code: string, name: string, symbol: string}> */
    public function currencies(): Collection
    {
        return collect(config('currencies.available', []))->keyBy('code');
    }

    /** @return Collection<string, array{code: string, name: string, symbol: string}> */
    public function enabled(): Collection
    {
        if ($this->enabledCurrencies !== null) {
            return collect($this->enabledCurrencies);
        }

        $codes = $this->setting('currency_enabled', implode(',', config('currencies.default_enabled', ['USD'])));

        return collect($this->enabledCurrencies = $this->currencies()
            ->only(array_values(array_filter(array_map('strtoupper', preg_split('/[,\s]+/', $codes) ?: []))))
            ->values()
            ->all());
    }

    public function current(): string
    {
        $requested = strtoupper((string) session('currency', $this->setting('currency_default', 'USD')));
        $enabled = $this->enabled();

        return $enabled->contains('code', $requested) ? $requested : (string) ($enabled->first()['code'] ?? 'USD');
    }

    public function set(string $code): string
    {
        $code = strtoupper($code);
        abort_unless($this->enabled()->contains('code', $code), 404);
        session(['currency' => $code]);

        return $code;
    }

    public function convert(float|int|string $amount, string $from = 'USD', ?string $to = null): float
    {
        $to ??= $this->current();
        $this->rates ??= json_decode((string) $this->setting('currency_rates', '{}'), true) ?: [];
        $rates = $this->rates;
        $fromRate = max(0.000001, (float) ($rates[strtoupper($from)] ?? 1));
        $toRate = max(0.000001, (float) ($rates[strtoupper($to)] ?? 1));

        return round(((float) $amount / $fromRate) * $toRate, 2);
    }

    public function format(float|int|string $amount, string $currency, ?string $locale = null): string
    {
        $formatter = new \NumberFormatter($locale ?: app()->getLocale(), \NumberFormatter::CURRENCY);

        return (string) ($formatter->formatCurrency((float) $amount, strtoupper($currency)) ?: number_format((float) $amount, 2).' '.strtoupper($currency));
    }

    private function setting(string $key, string $fallback): string
    {
        if (array_key_exists($key, $this->settings)) {
            return $this->settings[$key];
        }

        return $this->settings[$key] = Schema::hasTable('site_settings')
            ? (string) (SiteSetting::query()->where('key', $key)->value('value') ?: $fallback)
            : $fallback;
    }
}
