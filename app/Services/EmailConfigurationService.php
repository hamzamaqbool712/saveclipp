<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

class EmailConfigurationService
{
    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        if (! Schema::hasTable('site_settings')) {
            return $this->defaults();
        }

        return Cache::remember('email.settings', now()->addMinutes(10), function (): array {
            $values = SiteSetting::query()->whereIn('key', [
                'email_enabled', 'email_smtp_provider', 'email_smtp_host', 'email_smtp_port', 'email_smtp_encryption',
                'email_smtp_username', 'email_smtp_password', 'email_from_name', 'email_from_address',
                'email_reply_to', 'email_timeout',
            ])->pluck('value', 'key');

            return [
                'enabled' => $values->get('email_enabled') === '1',
                'provider' => $values->get('email_smtp_provider') ?: 'Custom SMTP',
                'host' => $values->get('email_smtp_host') ?: '',
                'port' => (int) ($values->get('email_smtp_port') ?: 587),
                'encryption' => $values->get('email_smtp_encryption') ?: 'tls',
                'username' => $values->get('email_smtp_username') ?: '',
                'password' => $this->decrypt($values->get('email_smtp_password')),
                'from_name' => $values->get('email_from_name') ?: config('app.name'),
                'from_address' => $values->get('email_from_address') ?: '',
                'reply_to' => $values->get('email_reply_to') ?: '',
                'timeout' => (int) ($values->get('email_timeout') ?: 10),
            ];
        });
    }

    public function apply(): void
    {
        $settings = $this->settings();
        $mailer = $settings['enabled'] && $settings['host'] && $settings['from_address'] ? 'smtp' : config('mail.default', 'log');
        $scheme = $settings['encryption'] === 'ssl' ? 'smtps' : null;

        Config::set([
            'mail.default' => $mailer,
            'mail.from.address' => $settings['from_address'] ?: config('mail.from.address'),
            'mail.from.name' => $settings['from_name'] ?: config('mail.from.name'),
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.scheme' => $scheme,
            'mail.mailers.smtp.host' => $settings['host'] ?: config('mail.mailers.smtp.host'),
            'mail.mailers.smtp.port' => $settings['port'],
            'mail.mailers.smtp.username' => $settings['username'] ?: null,
            'mail.mailers.smtp.password' => $settings['password'],
            'mail.mailers.smtp.timeout' => $settings['timeout'],
            'mail.reply_to.address' => $settings['reply_to'] ?: null,
        ]);
    }

    public function clearCache(): void
    {
        Cache::forget('email.settings');
        $this->apply();
    }

    public function isReady(): bool
    {
        $settings = $this->settings();

        return $settings['enabled'] && filled($settings['host']) && filled($settings['from_address']) && filled($settings['password']);
    }

    /** @return array<string, mixed> */
    private function defaults(): array
    {
        return ['enabled' => false, 'provider' => 'Custom SMTP', 'host' => '', 'port' => 587, 'encryption' => 'tls', 'username' => '', 'password' => null, 'from_name' => config('app.name'), 'from_address' => '', 'reply_to' => '', 'timeout' => 10];
    }

    private function decrypt(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
