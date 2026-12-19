<?php

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use App\Models\UserRating;
use App\Services\RatingService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class RatingSystemTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_can_submit_a_rating_and_live_average_updates(): void
    {
        $response = $this->postJson(route('ratings.store'), ['rating' => 5, 'comment' => 'Fast and clear.']);

        $response->assertCreated()->assertJsonPath('status', 'success')->assertJsonPath('average', 5);
        $this->assertDatabaseHas('user_ratings', ['rating' => 5, 'comment' => 'Fast and clear.', 'moderation_status' => 'approved']);
        $this->get(route('home'))->assertOk()->assertSee('5.0/5')->assertSee('Rate your experience');
    }

    public function test_guest_cannot_submit_twice_during_the_configured_cooldown(): void
    {
        $this->withCookie('saveclipp_rating_token', 'stable-guest-token')->postJson(route('ratings.store'), ['rating' => 4])->assertCreated();

        $this->withCookie('saveclipp_rating_token', 'stable-guest-token')->postJson(route('ratings.store'), ['rating' => 3])->assertTooManyRequests()->assertJsonPath('message', 'Thanks — you have already submitted feedback recently.');
        $this->assertSame(1, UserRating::query()->count());
    }

    public function test_rating_validation_and_guest_setting_are_enforced(): void
    {
        $this->postJson(route('ratings.store'), ['rating' => 6])->assertUnprocessable()->assertJsonValidationErrors(['rating']);

        SiteSetting::updateOrCreate(['key' => 'ratings_guest_enabled'], ['value' => '0', 'type' => 'boolean', 'is_public' => true]);
        app(RatingService::class)->forgetCache();
        $this->postJson(route('ratings.store'), ['rating' => 5])->assertForbidden();
    }

    public function test_admin_can_moderate_ratings_without_changing_negative_ratings_into_approved_content(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $rating = UserRating::create(['rating' => 1, 'comment' => 'Needs work', 'is_published' => true, 'moderation_status' => 'approved']);

        $this->actingAs($admin, 'admin')->get(route('admin.ratings.index'))->assertOk()->assertSeeText('Ratings & Feedback');
        $this->actingAs($admin, 'admin')->patch(route('admin.ratings.flag', $rating))->assertRedirect();
        $this->assertDatabaseHas('user_ratings', ['id' => $rating->id, 'rating' => 1, 'moderation_status' => 'flagged', 'is_published' => 0]);
    }

    public function test_rating_settings_keep_text_values_when_toggles_are_changed(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $this->actingAs($admin, 'admin')->put(route('admin.ratings.settings.update'), [
            'ratings_enabled' => 0,
            'ratings_popup_delay_ms' => 500,
            'ratings_cooldown_hours' => 24,
            'ratings_popup_heading' => 'Tell us what you think',
            'ratings_popup_description' => 'Your feedback helps.',
            'ratings_submit_label' => 'Send feedback',
            'ratings_not_now_label' => 'Later',
            'ratings_thank_you_heading' => 'Thanks',
            'ratings_thank_you_description' => 'We appreciate it.',
            'ratings_star_color' => '#8b5cf6',
            'ratings_animation_duration' => 400,
        ])->assertRedirect();

        $this->assertDatabaseHas('site_settings', ['key' => 'ratings_popup_heading', 'value' => 'Tell us what you think']);
        $this->assertDatabaseHas('site_settings', ['key' => 'ratings_enabled', 'value' => '0']);
    }
}
