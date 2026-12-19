<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendTemplatedEmail;
use App\Models\EmailLog;
use App\Models\EmailMedia;
use App\Models\EmailTemplate;
use App\Models\SiteSetting;
use App\Services\EmailConfigurationService;
use App\Services\EmailTemplateSanitizer;
use App\Services\EmailTemplateService;
use App\Services\SiteBrandingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\StreamedResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class EmailController extends Controller
{
    public function index(Request $request, EmailConfigurationService $configuration, EmailTemplateService $templates): View
    {
        $tab = $request->string('tab', 'smtp')->toString();
        $tab = in_array($tab, ['smtp', 'templates', 'logs'], true) ? $tab : 'smtp';
        $emailSettings = $configuration->settings();
        $templateQuery = EmailTemplate::query()->withTrashed();
        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $templateQuery->where(fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('subject', 'like', "%{$search}%")->orWhere('trigger_event', 'like', "%{$search}%"));
        }
        if ($request->filled('status') && in_array($request->string('status')->toString(), ['enabled', 'disabled', 'deleted'], true)) {
            $status = $request->string('status')->toString();
            $status === 'deleted' ? $templateQuery->onlyTrashed() : $templateQuery->where('is_enabled', $status === 'enabled')->whereNull('deleted_at');
        }
        $templatesList = $templateQuery->latest('updated_at')->paginate(12, ['*'], 'template_page')->withQueryString();
        $logQuery = $this->filteredLogs($request);
        $logs = $logQuery->latest('queued_at')->latest('id')->paginate(15, ['*'], 'log_page')->withQueryString();
        $logStats = [
            'total' => EmailLog::query()->count(),
            'sent' => EmailLog::query()->where('status', 'sent')->count(),
            'failed' => EmailLog::query()->where('status', 'failed')->count(),
            'queued' => EmailLog::query()->whereIn('status', ['queued', 'processing'])->count(),
        ];
        $logTemplates = EmailTemplate::query()->withTrashed()->orderBy('name')->get(['key', 'name']);
        $selected = $request->filled('template') ? EmailTemplate::query()->withTrashed()->where('key', $request->string('template')->toString())->first() : $templatesList->first();
        $preview = $selected ? $templates->preview($selected) : '';
        $media = EmailMedia::query()->latest()->limit(18)->get();
        $emailReady = $configuration->isReady();

        return view('admin.settings.email', compact('tab', 'emailSettings', 'emailReady', 'templatesList', 'logs', 'logStats', 'logTemplates', 'selected', 'preview', 'media'));
    }

    public function saveSettings(Request $request, EmailConfigurationService $configuration): RedirectResponse
    {
        $data = $request->validate([
            'email_enabled' => ['sometimes', 'boolean'],
            'email_smtp_provider' => ['required', 'string', 'max:80'],
            'email_smtp_host' => ['required_if:email_enabled,1', 'nullable', 'string', 'max:255'],
            'email_smtp_port' => ['required', 'integer', 'between:1,65535'],
            'email_smtp_encryption' => ['required', 'in:ssl,tls,none'],
            'email_smtp_username' => ['nullable', 'string', 'max:255'],
            'email_smtp_password' => ['nullable', 'string', 'max:500'],
            'email_from_name' => ['required', 'string', 'max:120'],
            'email_from_address' => ['required_if:email_enabled,1', 'nullable', 'email', 'max:255'],
            'email_reply_to' => ['nullable', 'email', 'max:255'],
            'email_timeout' => ['required', 'integer', 'between:1,120'],
        ]);

        $values = [
            'email_enabled' => $request->boolean('email_enabled'),
            'email_smtp_provider' => $data['email_smtp_provider'],
            'email_smtp_host' => $data['email_smtp_host'] ?? '',
            'email_smtp_port' => $data['email_smtp_port'],
            'email_smtp_encryption' => $data['email_smtp_encryption'],
            'email_smtp_username' => $data['email_smtp_username'] ?? '',
            'email_from_name' => $data['email_from_name'],
            'email_from_address' => $data['email_from_address'] ?? '',
            'email_reply_to' => $data['email_reply_to'] ?? '',
            'email_timeout' => $data['email_timeout'],
        ];
        foreach ($values as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value, 'type' => is_bool($value) ? 'boolean' : 'string']);
        }
        if ($request->filled('email_smtp_password')) {
            SiteSetting::updateOrCreate(['key' => 'email_smtp_password'], ['value' => Crypt::encryptString($request->string('email_smtp_password')->toString()), 'type' => 'encrypted']);
        }

        $configuration->clearCache();

        return back()->with('notice', 'Email configuration saved securely.');
    }

    public function testConnection(EmailConfigurationService $configuration): RedirectResponse
    {
        try {
            if (! $configuration->isReady()) {
                throw new \RuntimeException('Enable email delivery and save a complete SMTP configuration first.');
            }
            $configuration->apply();
            Mail::purge('smtp');
            $transport = Mail::mailer('smtp')->getSymfonyTransport();
            if (! method_exists($transport, 'start')) {
                throw new \RuntimeException('The configured mail transport does not support a connection test.');
            }
            $transport->start();
            if (method_exists($transport, 'stop')) {
                $transport->stop();
            }

            return back()->with('notice', 'SMTP connection verified successfully.');
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['email' => 'SMTP connection failed: '.$exception->getMessage()]);
        }
    }

    public function sendTest(Request $request, EmailTemplateService $templates, EmailConfigurationService $configuration): RedirectResponse
    {
        $data = $request->validate(['recipient' => ['required', 'email'], 'template_key' => ['nullable', 'exists:email_templates,key']]);
        if (! $configuration->isReady()) {
            return back()->withErrors(['email' => 'Save a complete, enabled SMTP configuration before sending a test email.']);
        }
        $key = $data['template_key'] ?: 'email_verification';
        try {
            $templates->sendNow($key, $data['recipient'], $this->previewVariables());

            return back()->with('notice', 'Test email sent to '.$data['recipient'].'.');
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['email' => 'Test email failed: '.$exception->getMessage()]);
        }
    }

    public function updateTemplate(Request $request, EmailTemplate $template, EmailTemplateSanitizer $sanitizer, EmailTemplateService $templates): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'subject' => ['required', 'string', 'max:255'], 'trigger_event' => ['nullable', 'string', 'max:120'], 'body_html' => ['required', 'string', 'max:100000'], 'is_enabled' => ['sometimes', 'boolean'], 'publish' => ['sometimes', 'boolean']]);
        $enabled = $request->boolean('is_enabled');
        if (in_array($template->key, ['email_verification', 'password_reset'], true) && ! $enabled) {
            return back()->withErrors(['template' => 'Essential authentication templates cannot be disabled.']);
        }
        $template->update([
            'name' => $data['name'], 'subject' => $data['subject'], 'trigger_event' => $data['trigger_event'] ?? null,
            'body_html' => $sanitizer->sanitize($data['body_html']), 'is_enabled' => $enabled,
            'published_at' => $request->boolean('publish') ? now() : null, 'updated_by' => $request->user('admin')->id,
        ]);
        if ($request->boolean('publish')) {
            $missing = $templates->validatePublished($template->fresh());
            if ($missing) {
                return back()->withErrors(['template' => 'Add the required variables before publishing: '.implode(', ', $missing)])->withInput();
            }
        }

        return redirect()->route('admin.settings.email', ['tab' => 'templates', 'template' => $template->key])->with('notice', 'Email template saved.');
    }

    public function duplicateTemplate(EmailTemplate $template): RedirectResponse
    {
        $key = Str::slug($template->key.'-copy');
        $suffix = 1;
        while (EmailTemplate::withTrashed()->where('key', $key)->exists()) {
            $key = Str::slug($template->key.'-copy-'.$suffix++);
        }
        $copy = $template->replicate();
        $copy->key = $key;
        $copy->name = $template->name.' copy';
        $copy->is_system = false;
        $copy->published_at = null;
        $copy->save();

        return redirect()->route('admin.settings.email', ['tab' => 'templates', 'template' => $copy->key])->with('notice', 'Template duplicated as a draft.');
    }

    public function destroyTemplate(EmailTemplate $template): RedirectResponse
    {
        $template->delete();

        return back()->with('notice', 'Template moved to the restore area.');
    }

    public function restoreTemplate(string $key): RedirectResponse
    {
        $template = EmailTemplate::withTrashed()->where('key', $key)->firstOrFail();
        $template->restore();
        $template->update(['body_html' => $template->default_body_html, 'is_enabled' => true, 'published_at' => now()]);

        return back()->with('notice', 'Default email template restored.');
    }

    public function retryLog(EmailLog $log): RedirectResponse
    {
        abort_unless($log->status === 'failed' && $log->template_key && $log->payload, 422, 'This email cannot be retried.');
        $log->update(['status' => 'queued', 'queued_at' => now(), 'failure_reason' => null, 'retry_count' => $log->retry_count + 1]);
        SendTemplatedEmail::dispatch($log->id, $log->template_key, $log->recipient, $log->payload)->afterCommit();

        return back()->with('notice', 'Email queued for retry.');
    }

    public function exportLogs(Request $request): StreamedResponse
    {
        $logs = $this->filteredLogs($request)->latest('queued_at')->latest('id')->get([
            'recipient', 'subject', 'template_key', 'queued_at', 'sent_at', 'status', 'retry_count',
        ]);

        return response()->streamDownload(function () use ($logs): void {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['Recipient', 'Subject', 'Template', 'Queued At', 'Sent At', 'Status', 'Retry Count']);
            foreach ($logs as $log) {
                fputcsv($stream, [
                    $log->recipient,
                    $log->subject,
                    $log->template_key,
                    optional($log->queued_at)->toDateTimeString(),
                    optional($log->sent_at)->toDateTimeString(),
                    $log->status,
                    $log->retry_count,
                ]);
            }
            fclose($stream);
        }, 'viddownloader-email-logs.csv', ['Content-Type' => 'text/csv']);
    }

    public function uploadMedia(Request $request): RedirectResponse
    {
        $data = $request->validate(['media' => ['required', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:4096'], 'alt_text' => ['nullable', 'string', 'max:160']]);
        $path = $data['media']->storePublicly('email-media', 'public');
        EmailMedia::create(['filename' => $data['media']->getClientOriginalName(), 'path' => $path, 'url' => Storage::disk('public')->url($path), 'alt_text' => $data['alt_text'] ?? null, 'mime_type' => $data['media']->getMimeType(), 'size' => $data['media']->getSize(), 'uploaded_by' => $request->user('admin')->id]);

        return back()->with('notice', 'Email media uploaded.');
    }

    public function destroyMedia(EmailMedia $media): RedirectResponse
    {
        Storage::disk('public')->delete($media->path);
        $media->delete();

        return back()->with('notice', 'Unused email media removed.');
    }

    /** @return array<string, string> */
    private function previewVariables(): array
    {
        $branding = app(SiteBrandingService::class)->settings();

        return ['user_name' => 'Alex Morgan', 'user_email' => 'alex@example.com', 'website_name' => $branding['name'], 'website_url' => config('app.url'), 'logo_url' => $branding['logo_url'], 'verification_url' => route('verification.notice'), 'password_reset_url' => route('password.request'), 'dashboard_url' => route('home'), 'plan_name' => 'Pro', 'subscription_price' => '$4.99 / month', 'payment_amount' => '$4.99', 'transaction_id' => 'txn_demo_123', 'renewal_date' => now()->addMonth()->toFormattedDateString(), 'expiry_date' => now()->addDays(7)->toFormattedDateString(), 'download_url' => route('home'), 'support_email' => config('mail.from.address'), 'current_year' => (string) now()->year, 'unsubscribe_url' => route('home')];
    }

    private function filteredLogs(Request $request)
    {
        $query = EmailLog::query();

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(fn ($builder) => $builder
                ->where('recipient', 'like', "%{$search}%")
                ->orWhere('subject', 'like', "%{$search}%"));
        }

        if ($request->filled('log_status') && in_array($request->string('log_status')->toString(), ['queued', 'processing', 'sent', 'failed'], true)) {
            $query->where('status', $request->string('log_status')->toString());
        }

        if ($request->filled('log_template')) {
            $query->where('template_key', $request->string('log_template')->toString());
        }

        if ($request->filled('date_from')) {
            $query->whereDate('queued_at', '>=', $request->date('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('queued_at', '<=', $request->date('date_to'));
        }

        return $query;
    }
}
