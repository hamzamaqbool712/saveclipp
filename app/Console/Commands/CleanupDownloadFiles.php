<?php

namespace App\Console\Commands;

use App\Models\DownloadJob;
use App\Models\SiteSetting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

#[Signature('downloads:cleanup')]
#[Description('Expire old download files and release duplicate-job fingerprints')]
class CleanupDownloadFiles extends Command
{
    public function handle(): int
    {
        if (Schema::hasTable('site_settings') && SiteSetting::query()->where('key', 'download_auto_cleanup_enabled')->value('value') === '0') {
            $this->info('Automatic expired-file cleanup is disabled.');

            return self::SUCCESS;
        }

        $expired = 0;

        DownloadJob::query()
            ->where('status', 'completed')
            ->whereNotNull('file_expires_at')
            ->where('file_expires_at', '<=', now())
            ->lazyById(200)
            ->each(function (DownloadJob $download) use (&$expired): void {
                $fileIsShared = $download->file_path && DownloadJob::query()
                    ->where('file_path', $download->file_path)
                    ->where('id', '!=', $download->id)
                    ->where('status', 'completed')
                    ->where(function ($query): void {
                        $query->whereNull('file_expires_at')->orWhere('file_expires_at', '>', now());
                    })
                    ->exists();
                if ($download->file_path && ! $fileIsShared) {
                    foreach (['local', 'public'] as $disk) {
                        $storage = Storage::disk($disk);

                        if ($storage->exists($download->file_path)) {
                            $storage->delete($download->file_path);
                        }
                    }
                }

                $download->update([
                    'status' => 'expired',
                    'expired_at' => now(),
                    'request_fingerprint' => null,
                ]);

                $expired++;
            });

        $released = DownloadJob::query()
            ->whereIn('status', ['failed', 'cancelled', 'expired'])
            ->whereNotNull('request_fingerprint')
            ->update(['request_fingerprint' => null]);

        $evicted = $this->enforceStorageLimit();

        $this->info("Expired {$expired} download(s), evicted {$evicted} cache file(s), and released {$released} duplicate lock(s).");

        return self::SUCCESS;
    }

    private function enforceStorageLimit(): int
    {
        $limitMb = Schema::hasTable('site_settings') ? (int) SiteSetting::query()->where('key', 'download_max_cache_storage')->value('value') : 0;
        if ($limitMb <= 0) {
            return 0;
        }

        $remaining = (int) DownloadJob::query()->where('status', 'completed')->sum('file_size');
        $limitBytes = $limitMb * 1024 * 1024;
        $evicted = 0;
        if ($remaining <= $limitBytes) {
            return 0;
        }

        DownloadJob::query()->where('status', 'completed')->whereNotNull('file_path')->orderBy('created_at')->orderBy('id')->cursor()->each(function (DownloadJob $download) use (&$remaining, $limitBytes, &$evicted): bool {
            if ($remaining <= $limitBytes) {
                return false;
            }
            if ($this->hasActiveFileReference($download)) {
                return true;
            }

            foreach (['local', 'public'] as $disk) {
                $storage = Storage::disk($disk);
                if ($storage->exists($download->file_path)) {
                    $storage->delete($download->file_path);
                }
            }
            $remaining -= (int) $download->file_size;
            $download->update(['status' => 'expired', 'expired_at' => now(), 'request_fingerprint' => null, 'error_message' => 'The cached file was evicted after reaching the configured storage limit.']);
            $evicted++;

            return true;
        });

        return $evicted;
    }

    private function hasActiveFileReference(DownloadJob $download): bool
    {
        return DownloadJob::query()->where('file_path', $download->file_path)->where('id', '!=', $download->id)->where('status', 'completed')->where(function ($query): void {
            $query->whereNull('file_expires_at')->orWhere('file_expires_at', '>', now());
        })->exists();
    }
}
