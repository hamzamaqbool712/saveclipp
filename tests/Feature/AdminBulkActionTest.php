<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AdminBulkActionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_can_delete_selected_advertisements_and_audit_the_action(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $first = Advertisement::create(['name' => 'First', 'placement' => 'between', 'is_enabled' => true]);
        $second = Advertisement::create(['name' => 'Second', 'placement' => 'footer', 'is_enabled' => true]);

        $response = $this->actingAs($admin, 'admin')->post(route('admin.advertisements.bulk'), [
            'ids' => [$first->id, $second->id],
            'action' => 'delete',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseMissing('advertisements', ['id' => $first->id]);
        $this->assertDatabaseMissing('advertisements', ['id' => $second->id]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $admin->id,
            'action' => 'bulk.delete',
        ]);
    }

    public function test_bulk_user_delete_skips_administrators(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $user = User::factory()->create(['is_admin' => false]);

        $response = $this->actingAs($admin, 'admin')->post(route('admin.users.bulk'), [
            'ids' => [$admin->id, $user->id],
            'action' => 'delete',
        ]);

        $response->assertRedirect()->assertSessionHas('notice');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $admin->id,
            'action' => 'bulk.delete',
        ]);
    }
}
