<?php

namespace App\Services;

use App\Models\ContactBlock;
use App\Models\ContactMessage;
use App\Models\SiteSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContactSecurityService
{
    /** @var array<string, array{default: string, type: string}> */
    private const DEFAULTS = [
        'contact_require_email_verification' => ['default' => '1', 'type' => 'boolean'],
        'contact_block_disposable_emails' => ['default' => '1', 'type' => 'boolean'],
        'contact_validate_email_domain' => ['default' => '1', 'type' => 'boolean'],
        'contact_spam_protection' => ['default' => '1', 'type' => 'boolean'],
        'contact_captcha_provider' => ['default' => 'none', 'type' => 'string'],
        'contact_captcha_site_key' => ['default' => '', 'type' => 'string'],
        'contact_captcha_secret' => ['default' => '', 'type' => 'encrypted'],
        'contact_otp_expiration' => ['default' => '10', 'type' => 'integer'],
        'contact_otp_resend_cooldown' => ['default' => '60', 'type' => 'integer'],
        'contact_otp_max_attempts' => ['default' => '5', 'type' => 'integer'],
        'contact_max_submissions_ip' => ['default' => '5', 'type' => 'integer'],
        'contact_max_submissions_email' => ['default' => '3', 'type' => 'integer'],
        'contact_duplicate_detection' => ['default' => '1', 'type' => 'boolean'],
        'contact_suspicious_url_filtering' => ['default' => '1', 'type' => 'boolean'],
        'contact_spam_keyword_filtering' => ['default' => '1', 'type' => 'boolean'],
        'contact_email_blacklist' => ['default' => '', 'type' => 'string'],
        'contact_domain_blacklist' => ['default' => "mailinator.com\ntemp-mail.org\n10minutemail.com\nguerrillamail.com", 'type' => 'string'],
        'contact_ip_blacklist' => ['default' => '', 'type' => 'string'],
        'contact_email_allowlist' => ['default' => '', 'type' => 'string'],
        'contact_spam_quarantine' => ['default' => '1', 'type' => 'boolean'],
        'contact_max_subject_length' => ['default' => '180', 'type' => 'integer'],
        'contact_max_message_length' => ['default' => '4000', 'type' => 'integer'],
        'contact_data_retention_days' => ['default' => '365', 'type' => 'integer'],
    ];

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $stored = SiteSetting::query()->whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key');
        $settings = [];
        foreach (self::DEFAULTS as $key => $definition) {
            $value = $stored->get($key, $definition['default']);
            if ($definition['type'] === 'encrypted') {
                try {
                    $value = $value ? Crypt::decryptString($value) : '';
                } catch (\Throwable) {
                    $value = '';
                }
            } elseif ($definition['type'] === 'boolean') {
                $value = $value === '1' || $value === true;
            } elseif ($definition['type'] === 'integer') {
                $value = (int) $value;
            }
            $settings[$key] = $value;
        }

        return $settings;
    }

    /** @return array{email: string, domain: string} */
    public function normalizeEmail(string $email): array
    {
        $normalized = Str::lower(trim($email));
        if (! filter_var($normalized, FILTER_VALIDATE_EMAIL) || str_contains($normalized, "\r") || str_contains($normalized, "\n")) {
            throw ValidationException::withMessages(['email' => 'Enter a valid email address.']);
        }

        [$local, $domain] = explode('@', $normalized, 2);
        $domain = rtrim($domain, '.');
        if ($local === '' || $domain === '' || ! preg_match('/^[a-z0-9.-]+$/i', $domain)) {
            throw ValidationException::withMessages(['email' => 'Enter a valid email address.']);
        }

        return ['email' => $local.'@'.$domain, 'domain' => $domain];
    }

    /** @return array{flags: list<string>, score: int, fingerprint: string} */
    public function inspect(Request $request, string $email, string $subject, string $message): array
    {
        $settings = $this->settings();
        $ip = (string) $request->ip();
        $normalized = $this->normalizeEmail($email);
        $email = $normalized['email'];
        $domain = $normalized['domain'];
        $lines = fn (string $value): array => array_values(array_filter(array_map(static fn (string $line): string => Str::lower(trim($line)), preg_split('/[\r\n,]+/', $value) ?: [])));

        if (in_array($ip, $lines((string) $settings['contact_ip_blacklist']), true)) {
            throw ValidationException::withMessages(['email' => 'We could not accept this request.']);
        }
        $allowlisted = in_array($email, $lines((string) $settings['contact_email_allowlist']), true) || in_array($domain, $lines((string) $settings['contact_email_allowlist']), true);
        if (ContactBlock::query()->where('is_active', true)->where(function ($query) use ($email, $domain, $ip): void {
            $query->where(fn ($inner) => $inner->where('type', 'email')->where('value', $email))->orWhere(fn ($inner) => $inner->where('type', 'domain')->where('value', $domain))->orWhere(fn ($inner) => $inner->where('type', 'ip')->where('value', $ip));
        })->exists()) {
            throw ValidationException::withMessages(['email' => 'Please use a different contact address.']);
        }
        if (in_array($email, $lines((string) $settings['contact_email_blacklist']), true) || ($settings['contact_block_disposable_emails'] && ! $allowlisted && in_array($domain, $lines((string) $settings['contact_domain_blacklist']), true))) {
            throw ValidationException::withMessages(['email' => 'Please use a different email address.']);
        }
        if ($settings['contact_validate_email_domain'] && ! $this->domainHasMailRecord($domain)) {
            throw ValidationException::withMessages(['email' => 'We could not validate that email domain.']);
        }

        $ipKey = 'contact-submit:ip:'.$ip;
        $emailKey = 'contact-submit:email:'.hash('sha256', $email);
        if (RateLimiter::tooManyAttempts($ipKey, (int) $settings['contact_max_submissions_ip']) || RateLimiter::tooManyAttempts($emailKey, (int) $settings['contact_max_submissions_email'])) {
            throw ValidationException::withMessages(['email' => 'Please wait a little before trying again.']);
        }
        RateLimiter::hit($ipKey, 3600);
        RateLimiter::hit($emailKey, 3600);

        $flags = [];
        $score = 0;
        $fingerprint = hash('sha256', $email.'|'.Str::lower(trim($subject)).'|'.Str::lower(trim($message)));
        if ($settings['contact_duplicate_detection'] && ContactMessage::query()->where('fingerprint', $fingerprint)->where('created_at', '>=', now()->subHours(24))->exists()) {
            throw ValidationException::withMessages(['message' => 'We have already received this message.']);
        }
        if ($settings['contact_suspicious_url_filtering'] && preg_match_all('/https?:\/\/|www\./i', $message, $matches) > 2) {
            $flags[] = 'multiple_urls';
            $score += 3;
        }
        if ($settings['contact_spam_keyword_filtering'] && preg_match('/\b(casino|viagra|crypto investment|buy followers|seo backlink)\b/i', $subject.' '.$message)) {
            $flags[] = 'spam_keyword';
            $score += 4;
        }
        if (preg_match('/<\/?(script|iframe|object|form)\b|[\x00-\x08\x0B\x0C\x0E-\x1F]/i', $subject.' '.$message)) {
            throw ValidationException::withMessages(['message' => 'Please remove unsupported characters from your message.']);
        }

        return ['flags' => $flags, 'score' => $score, 'fingerprint' => $fingerprint];
    }

    public function verifyCaptcha(Request $request): void
    {
        $settings = $this->settings();
        $provider = (string) $settings['contact_captcha_provider'];
        if ($provider === 'none') {
            return;
        }
        $token = trim((string) $request->input('captcha_token'));
        if ($token === '' || (string) $settings['contact_captcha_secret'] === '') {
            throw ValidationException::withMessages(['captcha_token' => 'Please complete the security check.']);
        }
        $endpoint = $provider === 'turnstile' ? 'https://challenges.cloudflare.com/turnstile/v0/siteverify' : 'https://www.google.com/recaptcha/api/siteverify';
        try {
            $valid = Http::asForm()->timeout(5)->post($endpoint, ['secret' => $settings['contact_captcha_secret'], 'response' => $token, 'remoteip' => $request->ip()])->json('success') === true;
        } catch (\Throwable) {
            $valid = false;
        }
        if (! $valid) {
            throw ValidationException::withMessages(['captcha_token' => 'Please complete the security check again.']);
        }
    }

    public function domainHasMailRecord(string $domain): bool
    {
        if (! function_exists('checkdnsrr')) {
            return true;
        }

        return checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A') || checkdnsrr($domain, 'AAAA');
    }

    /** @param array<string, mixed> $data */
    public function sanitizePayload(array $data): array
    {
        return ['name' => trim(strip_tags((string) $data['name'])), 'email' => $this->normalizeEmail((string) $data['email'])['email'], 'subject' => trim(strip_tags((string) $data['subject'])), 'message' => trim(strip_tags((string) $data['message']))];
    }
}
