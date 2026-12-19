<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Models\UserRating;
use App\Services\RatingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\StreamedResponse;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RatingController extends Controller
{
    public function index(Request $request, RatingService $ratings): View
    {
        $query = UserRating::query()->with('user:id,name,email')->latest('created_at')->latest('id');
        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();
        $score = $request->integer('rating');
        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('comment', 'like', '%'.$search.'%')->orWhereHas('user', fn ($user) => $user->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'));
            });
        }
        if (in_array($status, ['approved', 'flagged', 'spam'], true)) {
            $query->where('moderation_status', $status);
        }
        if ($score >= 1 && $score <= 5) {
            $query->where('rating', $score);
        }

        $items = $query->paginate(20)->withQueryString();
        $summary = $ratings->summary();
        $settings = $ratings->settings();

        return view('admin.ratings.index', compact('items', 'summary', 'settings', 'search', 'status', 'score'));
    }

    public function show(UserRating $rating): View
    {
        $rating->load('user:id,name,email');

        return view('admin.ratings.show', compact('rating'));
    }

    public function updateSettings(Request $request, RatingService $ratings): RedirectResponse
    {
        $data = $request->validate([
            'ratings_enabled' => ['sometimes', 'boolean'], 'ratings_homepage_link_visible' => ['sometimes', 'boolean'],
            'ratings_auto_popup_enabled' => ['sometimes', 'boolean'], 'ratings_guest_enabled' => ['sometimes', 'boolean'],
            'ratings_popup_delay_ms' => ['required', 'integer', 'min:0', 'max:60000'], 'ratings_cooldown_hours' => ['required', 'integer', 'min:0', 'max:8760'],
            'ratings_feedback_enabled' => ['sometimes', 'boolean'], 'ratings_feedback_required' => ['sometimes', 'boolean'],
            'ratings_popup_heading' => ['required', 'string', 'max:120'], 'ratings_popup_description' => ['required', 'string', 'max:255'],
            'ratings_submit_label' => ['required', 'string', 'max:60'], 'ratings_not_now_label' => ['required', 'string', 'max:60'],
            'ratings_thank_you_heading' => ['required', 'string', 'max:120'], 'ratings_thank_you_description' => ['required', 'string', 'max:255'],
            'ratings_star_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'ratings_animation_duration' => ['required', 'integer', 'min:200', 'max:1000'],
        ]);
        foreach (['ratings_enabled', 'ratings_homepage_link_visible', 'ratings_auto_popup_enabled', 'ratings_guest_enabled', 'ratings_feedback_enabled', 'ratings_feedback_required'] as $key) {
            $data[$key] = $request->boolean($key);
        }
        foreach ($data as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value, 'type' => is_bool($value) ? 'boolean' : (is_int($value) ? 'integer' : 'string'), 'is_public' => true]);
        }
        $ratings->forgetCache();

        return back()->with('notice', 'Ratings settings saved.');
    }

    public function approve(UserRating $rating, RatingService $ratings): RedirectResponse
    {
        $rating->update(['is_published' => true, 'moderation_status' => 'approved', 'moderated_at' => now(), 'moderated_by' => auth('admin')->id()]);
        $ratings->forgetCache();

        return back()->with('notice', 'Rating approved.');
    }

    public function flag(UserRating $rating, RatingService $ratings): RedirectResponse
    {
        $rating->update(['is_published' => false, 'moderation_status' => 'flagged', 'moderated_at' => now(), 'moderated_by' => auth('admin')->id()]);
        $ratings->forgetCache();

        return back()->with('notice', 'Rating flagged and removed from the public average.');
    }

    public function destroy(UserRating $rating, RatingService $ratings): RedirectResponse
    {
        $rating->delete();
        $ratings->forgetCache();

        return back()->with('notice', 'Rating deleted.');
    }

    public function bulk(Request $request, RatingService $ratings): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer', 'exists:user_ratings,id'], 'action' => ['required', Rule::in(['approve', 'flag', 'delete'])]]);
        $query = UserRating::query()->whereIn('id', $data['ids']);
        if ($data['action'] === 'delete') {
            $query->delete();
        } else {
            $query->update(['is_published' => $data['action'] === 'approve', 'moderation_status' => $data['action'] === 'approve' ? 'approved' : 'flagged', 'moderated_at' => now(), 'moderated_by' => auth('admin')->id()]);
        }
        $ratings->forgetCache();

        return back()->with('notice', 'Selected ratings updated.');
    }

    public function export(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'wb');
            fputcsv($handle, ['User', 'Email', 'Rating', 'Feedback', 'Status', 'Submitted']);
            UserRating::query()->with('user:id,name,email')->latest('created_at')->chunkById(250, function ($ratings) use ($handle): void {
                foreach ($ratings as $rating) {
                    fputcsv($handle, [$rating->user?->name ?: 'Guest', $rating->user?->email ?: '', $rating->rating, $rating->comment, $rating->moderation_status, $rating->created_at?->toIso8601String()]);
                }
            });
            fclose($handle);
        }, 'ratings-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
