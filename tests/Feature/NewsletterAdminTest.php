<?php

namespace Tests\Feature;

use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class NewsletterAdminTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_can_subscribe_and_unsubscribe_a_newsletter_record(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $subscriber = NewsletterSubscriber::create(['email' => 'reader@example.com', 'status' => 'active', 'subscribed_at' => now()]);

        $this->actingAs($admin, 'admin')->patch(route('admin.newsletter.unsubscribe', $subscriber))->assertRedirect();
        $this->assertDatabaseHas('newsletter_subscribers', ['id' => $subscriber->id, 'status' => 'unsubscribed']);

        $this->actingAs($admin, 'admin')->patch(route('admin.newsletter.subscribe', $subscriber))->assertRedirect();
        $this->assertDatabaseHas('newsletter_subscribers', ['id' => $subscriber->id, 'status' => 'active', 'unsubscribed_at' => null]);
    }

    public function test_newsletter_admin_page_exposes_subscription_actions(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $subscriber = NewsletterSubscriber::create(['email' => 'reader@example.com', 'status' => 'active', 'subscribed_at' => now()]);

        $this->actingAs($admin, 'admin')->get(route('admin.newsletter'))
            ->assertOk()
            ->assertSee('Unsubscribe')
            ->assertSee(route('admin.newsletter.unsubscribe', $subscriber), false);
    }
}
