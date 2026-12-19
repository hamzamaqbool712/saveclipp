<?php

namespace App\Http\Controllers;

use App\Models\UserRating;
use App\Services\RatingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RatingController extends Controller
{
    public function store(Request $request, RatingService $ratings): JsonResponse
    {
        $settings = $ratings->settings();
        abort_unless(filter_var($settings['ratings_enabled'], FILTER_VALIDATE_BOOLEAN), 404);

        $user = auth('web')->user();
        abort_if(! $user && ! filter_var($settings['ratings_guest_enabled'], FILTER_VALIDATE_BOOLEAN), 403, 'Guest ratings are disabled.');

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);
        $comment = trim((string) ($data['comment'] ?? ''));
        if (filter_var($settings['ratings_feedback_required'], FILTER_VALIDATE_BOOLEAN) && $comment === '') {
            return response()->json(['message' => 'Please share a short comment with your rating.'], 422);
        }

        $guestToken = $request->cookie('saveclipp_rating_token') ?: Str::random(48);
        $identity = $user ? 'user:'.$user->getKey() : 'guest:'.$guestToken;
        $submissionKey = hash('sha256', config('app.key').'|'.$identity);
        $cooldownHours = max(0, (int) $settings['ratings_cooldown_hours']);
        $ipHash = hash('sha256', config('app.key').'|'.$request->ip());
        $recent = UserRating::query()->where(function ($query) use ($submissionKey, $ipHash): void {
            $query->where('submission_key', $submissionKey)->orWhere('ip_hash', $ipHash);
        })->when($cooldownHours > 0, fn ($query) => $query->where('created_at', '>=', now()->subHours($cooldownHours)))->exists();
        if ($recent) {
            return response()->json(['message' => 'Thanks — you have already submitted feedback recently.'], 429);
        }

        $rating = UserRating::create([
            'user_id' => $user?->getKey(),
            'rating' => $data['rating'],
            'comment' => $comment !== '' ? $comment : null,
            'submission_key' => $submissionKey,
            'ip_hash' => $ipHash,
            'is_published' => true,
            'moderation_status' => 'approved',
        ]);
        $ratings->forgetCache();

        return response()->json(['status' => 'success', 'message' => 'Thank you for your feedback!', 'average' => $ratings->average(), 'rating' => $rating->rating], 201)->withCookie(cookie('saveclipp_rating_token', $guestToken, 525600, '/', null, $request->isSecure(), true, false, 'lax'));
    }
}
