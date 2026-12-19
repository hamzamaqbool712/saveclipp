<?php

namespace App\Jobs;

use App\Models\EmailLog;
use App\Services\EmailTemplateService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendTemplatedEmail implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [10, 60, 180];

    /** @param array<int, string> $attachmentPaths */
    public function __construct(public int $logId, public string $templateKey, public string $recipient, public array $variables, public array $attachmentPaths = []) {}

    public function handle(EmailTemplateService $templates): void
    {
        $templates->sendLogged($this->logId, $this->templateKey, $this->recipient, $this->variables, $this->attachmentPaths);
    }

    public function failed(?\Throwable $exception): void
    {
        EmailLog::query()->whereKey($this->logId)->update(['status' => 'failed', 'failure_reason' => $exception?->getMessage(), 'retry_count' => $this->attempts()]);
    }
}
