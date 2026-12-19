<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MarketingPagesTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_blog_search_returns_matching_articles(): void
    {
        $response = $this->get('/blog?q=quality');

        $response->assertOk()
            ->assertViewHas('articles', fn ($articles): bool => $articles->count() === 1)
            ->assertSee('How to choose the right format and quality');
    }

    public function test_pricing_page_renders_dynamic_plan_comparison(): void
    {
        $response = $this->get('/pricing');

        $response->assertOk()
            ->assertSee('Compare plans')
            ->assertSee('Most Popular')
            ->assertSee('Unlimited downloads');
    }

    public function test_contact_form_requires_a_subject(): void
    {
        $response = $this->from('/contact')->post('/contact', ['name' => 'Ava Stone', 'email' => 'ava@example.com', 'message' => 'Please help.']);

        $response->assertRedirect('/contact')->assertSessionHasErrors('subject');
    }
}
