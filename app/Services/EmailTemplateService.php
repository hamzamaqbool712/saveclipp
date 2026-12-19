<?php

namespace App\Services;

use App\Jobs\SendTemplatedEmail;
use App\Mail\TemplatedMail;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class EmailTemplateService
{
    public function __construct(private EmailTemplateSanitizer $sanitizer, private EmailConfigurationService $configuration, private SiteBrandingService $branding) {}

    /** @param array<int, string> $attachmentPaths */
    public function queue(string $key, string $recipient, array $variables, ?string $event = null, array $attachmentPaths = []): ?EmailLog
    {
        if (! $this->configuration->isReady()) {
            return null;
        }

        $template = EmailTemplate::query()->where('key', $key)->where('is_enabled', true)->whereNotNull('published_at')->first();
        if (! $template) {
            return null;
        }

        $log = $this->queueLog($key, $recipient, $variables, $event);
        SendTemplatedEmail::dispatch($log->id, $template->key, $recipient, $variables, $attachmentPaths)->afterCommit();

        return $log;
    }

    /** @param array<int, string> $attachmentPaths */
    public function sendLogged(int $logId, string $key, string $recipient, array $variables, array $attachmentPaths = []): void
    {
        if (! $this->configuration->isReady()) {
            throw new RuntimeException('Email delivery is disabled or the SMTP configuration is incomplete.');
        }

        $variables = $this->normalizeVariables($variables);
        $log = EmailLog::query()->findOrFail($logId);
        $template = EmailTemplate::query()->where('key', $key)->where('is_enabled', true)->whereNotNull('published_at')->firstOrFail();
        $body = $this->render($template, $variables);
        Mail::to($recipient)->send(new TemplatedMail($this->replace($variables['email_subject'] ?? $template->subject, $variables), $body, $this->configuration->settings()['reply_to'] ?: null, $attachmentPaths));
        $log->update(['status' => 'sent', 'sent_at' => now(), 'failure_reason' => null, 'retry_count' => max(0, (int) $log->retry_count)]);
    }

    /** @param array<int, string> $attachmentPaths */
    public function sendNow(string $key, string $recipient, array $variables, ?string $event = null, array $attachmentPaths = []): EmailLog
    {
        $log = $this->queueLog($key, $recipient, $variables, $event);
        try {
            $this->sendLogged($log->id, $key, $recipient, $variables, $attachmentPaths);
        } catch (\Throwable $exception) {
            $log->update(['status' => 'failed', 'failure_reason' => $exception->getMessage()]);
            throw $exception;
        }

        return $log->fresh();
    }

    public function queueLog(string $key, string $recipient, array $variables, ?string $event = null): EmailLog
    {
        $variables = $this->normalizeVariables($variables);
        $template = EmailTemplate::query()->where('key', $key)->where('is_enabled', true)->whereNotNull('published_at')->firstOrFail();

        return EmailLog::create([
            'recipient' => $recipient,
            'subject' => $this->replace($variables['email_subject'] ?? $template->subject, $variables),
            'template_key' => $template->key,
            'trigger_event' => $event ?: $template->trigger_event,
            'queued_at' => now(),
            'status' => 'queued',
            'payload' => $variables,
            'metadata' => ['variables' => array_keys($variables)],
        ]);
    }

    public function render(EmailTemplate $template, array $variables): string
    {
        return $this->replace($this->sanitizer->sanitize($template->body_html), $variables);
    }

    public function preview(EmailTemplate $template): string
    {
        $variables = [
            'user_name' => 'Alex Morgan', 'user_email' => 'alex@example.com', 'website_name' => $this->branding->name(),
            'website_url' => config('app.url'), 'logo_url' => $this->branding->logoUrl() ?: '', 'verification_url' => route('verification.notice'),
            'password_reset_url' => route('password.request'), 'plan_name' => 'Pro', 'subscription_price' => '$4.99 / month',
            'payment_amount' => '$4.99', 'transaction_id' => 'txn_demo_123', 'renewal_date' => now()->addMonth()->toFormattedDateString(),
            'expiry_date' => now()->addDays(7)->toFormattedDateString(), 'download_url' => route('home'), 'dashboard_url' => route('home'),
            'support_email' => config('mail.from.address'), 'current_year' => (string) now()->year, 'unsubscribe_url' => route('home'),
        ];

        return $this->render($template, $variables);
    }

    public function validatePublished(EmailTemplate $template): array
    {
        $tokens = $this->tokens($template->subject.' '.$template->body_html);

        return array_values(array_diff($template->required_variables ?? [], $tokens));
    }

    /** @return array<int, string> */
    private function tokens(string $content): array
    {
        preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', $content, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }

    private function replace(string $content, array $variables): string
    {
        $content = $this->branding->replaceLegacyBrandName($content);
        $safe = collect($variables)->map(function ($value, string $key): string {
            if (in_array($key, ['reply_html', 'message_html'], true)) {
                return $this->sanitizer->sanitize((string) $value);
            }

            return e((string) $value);
        })->all();

        return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', static fn (array $match): string => $safe[$match[1]] ?? '', $content) ?? $content;
    }

    /** @param array<string, mixed> $variables */
    private function normalizeVariables(array $variables): array
    {
        return array_merge([
            'website_name' => $this->branding->name(), 'website_url' => config('app.url'), 'logo_url' => $this->branding->logoUrl() ?: '', 'dashboard_url' => route('home'),
            'support_email' => config('mail.from.address'), 'current_year' => (string) now()->year,
        ], $variables, [
            'website_name' => $this->branding->name(),
            'logo_url' => $this->branding->logoUrl() ?: '',
        ]);
    }
}
