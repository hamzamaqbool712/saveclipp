<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_registration_creates_an_account_and_sends_verification(): void
    {
        Notification::fake();

        $response = $this->post('/register', ['name' => 'Ava Stone', 'email' => 'ava@example.com', 'password' => 'password123', 'password_confirmation' => 'password123']);

        $response->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'ava@example.com')->firstOrFail();
        $this->assertModelExists($user);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_unverified_user_is_redirected_to_email_verification_before_dashboard(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertRedirect(route('verification.notice'));
    }

    public function test_verification_resend_has_a_sixty_second_cooldown(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->post(route('verification.send'));

        $response->assertRedirect();
        $response->assertSessionHas('status', 'A fresh verification link has been sent.');
        $this->assertGreaterThanOrEqual(now()->addSeconds(59)->timestamp, session('verification_resend_available_at'));
        Notification::assertSentTo($user, VerifyEmail::class);

        $cooldownResponse = $this->actingAs($user)->post(route('verification.send'));

        $cooldownResponse->assertRedirect();
        $cooldownResponse->assertSessionHasErrors('verification');
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_verified_user_can_sign_in_to_dashboard(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password123']);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_auth_cards_include_a_home_link(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Go to home')
            ->assertSee('href="'.route('home').'"', false);

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Go to home')
            ->assertSee('href="'.route('home').'"', false);
    }
}
