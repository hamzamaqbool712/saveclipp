<?php

namespace App\Console\Commands;

use App\Models\AdvancedMediaJob;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('advanced-media:cleanup')]
#[Description('Clean expired Advanced Media temporary files')]
class CleanAdvancedMedia extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $removed = 0;
        AdvancedMediaJob::query()->where(function ($query): void {
            $query->where('expires_at', '<', now())->orWhere(function ($nested): void {
                $nested->whereIn('status', ['failed', 'cancelled'])->where('created_at', '<', now()->subDay());
            });
        })->chunkById(100, function ($jobs) use (&$removed): void {
            foreach ($jobs as $job) {
                foreach (array_filter([$job->input_path, $job->output_path]) as $path) {
                    if (Storage::disk('local')->exists($path)) {
                        Storage::disk('local')->delete($path);
                        $removed++;
                    }
                }
                $job->update(['input_path' => null, 'output_path' => null]);
            }
        });
        $this->info('Removed '.$removed.' expired Advanced Media files.');

        return self::SUCCESS;
    }
}
