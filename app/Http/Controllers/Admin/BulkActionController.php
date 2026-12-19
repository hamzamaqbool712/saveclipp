<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Advertisement;
use App\Models\DownloadJob;
use App\Models\FooterSection;
use App\Models\FooterSocial;
use App\Models\LandingStatistic;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BulkActionController extends Controller
{
    public function __invoke(Request $request, string $resource): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct'],
            'action' => ['required', Rule::in(['delete', 'enable', 'disable'])],
        ]);
        $modelClass = $this->modelFor($resource);
        $records = $modelClass::query()->whereIn('id', $data['ids'])->get();
        abort_unless($records->count() === count($data['ids']), 422, 'One or more selected records no longer exist.');

        $affected = 0;
        $skipped = 0;
        DB::transaction(function () use ($request, $resource, $data, $records, $modelClass, &$affected, &$skipped): void {
            foreach ($records as $record) {
                if ($resource === 'users' && ($record->is_admin || $record->id === $request->user('admin')->id)) {
                    $skipped++;

                    continue;
                }

                if ($data['action'] === 'delete') {
                    $record->delete();
                    $affected++;

                    continue;
                }

                if (! in_array($resource, ['advertisements', 'footer-sections', 'footer-socials', 'statistics'], true)) {
                    $skipped++;

                    continue;
                }

                $record->update(['is_enabled' => $data['action'] === 'enable']);
                $affected++;
            }

            AdminActivityLog::create([
                'admin_user_id' => $request->user('admin')->id,
                'action' => 'bulk.'.$data['action'],
                'target_type' => $modelClass,
                'target_id' => null,
                'ip_address' => $request->ip(),
                'metadata' => ['resource' => $resource, 'requested_ids' => $data['ids'], 'affected' => $affected, 'skipped' => $skipped],
            ]);
        });

        $message = $affected.' '.str_replace('-', ' ', $resource).' record'.($affected === 1 ? '' : 's').' '.$data['action'].'d.';
        if ($skipped > 0) {
            $message .= ' '.$skipped.' protected or unsupported record'.($skipped === 1 ? '' : 's').' skipped.';
        }

        return back()->with('notice', $message);
    }

    private function modelFor(string $resource): string
    {
        return match ($resource) {
            'downloads' => DownloadJob::class,
            'users' => User::class,
            'advertisements' => Advertisement::class,
            'footer-sections' => FooterSection::class,
            'footer-socials' => FooterSocial::class,
            'statistics' => LandingStatistic::class,
            default => abort(404),
        };
    }
}
