<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use App\Notifications\AdminPasswordResetNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_admin_routes_redirect_to_admin_login(): void
    {
        $response = $this->get(route('admin.dashboard'));

        $response->assertRedirect(route('admin.login'));
    }

    public function test_regular_user_cannot_access_admin_dashboard(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $response = $this->actingAs($user, 'admin')->get(route('admin.dashboard'));

        $response->assertForbidden();
    }

    public function test_admin_dashboard_uses_real_empty_metrics_and_plan_values(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $plan = Plan::where('slug', 'pro')->firstOrFail();

        $response = $this->actingAs($admin, 'admin')->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Total Users');
        $this->assertDatabaseHas('plans', ['id' => $plan->id, 'monthly_price' => $plan->monthly_price]);
        $response->assertSee('No download records in this period.');
    }

    public function test_admin_can_update_plan_values(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $plan = Plan::where('slug', 'pro')->firstOrFail();

        $response = $this->actingAs($admin, 'admin')->patch(route('admin.plans.update', $plan), ['name' => 'Pro', 'description' => 'Updated', 'monthly_price' => '7.50', 'annual_price' => '75.00', 'download_limit' => null, 'max_quality' => '4K']);

        $response->assertRedirect();
        $this->assertDatabaseHas('plans', ['id' => $plan->id, 'monthly_price' => '7.50', 'annual_price' => '75.00']);
    }

    public function test_admin_can_log_in_through_the_admin_login_form(): void
    {
        $admin = User::factory()->create(['email' => 'admin-login@example.com', 'is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->post(route('admin.login.store'), ['email' => $admin->email, 'password' => 'password']);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_admin_login_always_lands_in_the_admin_workspace(): void
    {
        $admin = User::factory()->create(['email' => 'admin-redirect@example.com', 'is_admin' => true, 'admin_role' => 'super_admin']);
        $this->from(route('dashboard'))
            ->post(route('admin.login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_customer_session_cannot_enter_admin_routes(): void
    {
        $customer = User::factory()->create(['email' => 'customer-portal@example.com']);

        $response = $this->actingAs($customer, 'web')->get(route('admin.dashboard'));

        $response->assertRedirect(route('admin.login'));
    }

    public function test_customer_and_admin_sessions_can_coexist_and_logout_independently(): void
    {
        $customer = User::factory()->create(['email' => 'customer-session@example.com']);
        $admin = User::factory()->create(['email' => 'admin-session@example.com', 'is_admin' => true, 'admin_role' => 'super_admin']);

        $this->post(route('login.store'), ['email' => $customer->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->post(route('admin.login.store'), ['email' => $admin->email, 'password' => 'password'])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($customer, 'web');
        $this->assertAuthenticatedAs($admin, 'admin');

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->assertAuthenticatedAs($customer, 'web');
        $this->assertGuest('admin');

        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest('web');
    }

    public function test_admin_password_reset_uses_the_admin_broker_and_portal_url(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['email' => 'admin-reset@example.com', 'is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->post(route('admin.password.email'), ['email' => $admin->email]);

        $response->assertRedirect();
        $this->assertDatabaseHas('admin_password_reset_tokens', ['email' => $admin->email]);
        Notification::assertSentTo($admin, AdminPasswordResetNotification::class);
        $this->assertStringContainsString('/admin/reset-password/', Notification::sent($admin, AdminPasswordResetNotification::class)->first()->toMail($admin)->actionUrl);
    }
}
