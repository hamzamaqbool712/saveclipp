<?php

namespace Tests\Feature;

use App\Models\FooterSection;
use App\Models\FooterSocial;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class FooterCmsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_can_view_footer_cms_with_seeded_content(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->get(route('admin.content.footer'));

        $response->assertOk()->assertSee('Footer Management')->assertSee('Quick Links')->assertSee('Social media');
    }

    public function test_footer_cms_changes_are_rendered_on_public_pages(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $this->actingAs($admin, 'admin')->post(route('admin.content.footer.sections.store'), ['name' => 'Custom', 'sort_order' => 10])->assertRedirect();
        $section = FooterSection::where('name', 'Custom')->firstOrFail();

        $this->actingAs($admin, 'admin')->post(route('admin.content.footer.links.store'), [
            'footer_section_id' => $section->id,
            'label' => 'Status',
            'url' => '/status',
            'link_type' => 'internal',
            'sort_order' => 1,
            'is_enabled' => 1,
        ])->assertRedirect();

        $this->actingAs($admin, 'admin')->put(route('admin.content.footer.settings'), [
            'footer_company_name' => 'Footer CMS',
            'footer_description' => 'Managed description',
            'footer_copyright_text' => 'All rights reserved.',
            'footer_copyright_year' => '2026',
            'footer_background_color' => '#101638',
            'footer_text_color' => '#ffffff',
            'footer_newsletter_heading' => 'Stay Updated',
            'footer_newsletter_description' => 'News',
            'footer_newsletter_placeholder' => 'Email',
            'footer_newsletter_button' => 'Join',
            'footer_newsletter_success' => 'Thanks',
            'footer_newsletter_error' => 'Try again',
            'footer_enabled' => 1,
            'footer_newsletter_enabled' => 1,
        ])->assertRedirect();

        $this->get(route('home'))->assertOk()->assertSee('Footer CMS')->assertSee('Custom')->assertSee('Status');
        $this->assertDatabaseHas('site_settings', ['key' => 'footer_company_name', 'value' => 'Footer CMS']);
    }

    public function test_disabled_social_profiles_are_not_rendered_publicly(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $social = FooterSocial::where('name', 'YouTube')->firstOrFail();

        $this->actingAs($admin, 'admin')->patch(route('admin.content.footer.socials.toggle', $social))->assertRedirect();

        $this->get(route('home'))->assertOk()->assertDontSee('https://youtube.com');
    }

    public function test_cms_index_links_to_faq_contact_messages_and_newsletter(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $this->actingAs($admin, 'admin')->get(route('admin.content.index'))
            ->assertOk()
            ->assertSee(route('admin.content.pricing').'#faqs', false)
            ->assertSee(route('admin.contact-inbox.index'), false)
            ->assertSee(route('admin.newsletter'), false);
    }
}
