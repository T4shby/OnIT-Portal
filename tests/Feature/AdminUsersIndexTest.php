<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUsersIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_users_index_loads(): void
    {
        $client = Client::factory()->create(['name' => 'Acme Corp']);
        User::factory()->create([
            'client_id' => $client->id,
            'role' => UserRole::ClientRequester,
        ]);

        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertOk();
        $response->assertSee('Portal Users');
        $response->assertSee('Acme Corp');
    }

    public function test_client_user_list_keeps_portal_users_nav_active(): void
    {
        $client = Client::factory()->create(['name' => 'Acme Corp']);
        User::factory()->create([
            'client_id' => $client->id,
            'role' => UserRole::ClientRequester,
        ]);

        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);

        $html = $this->actingAs($admin)
            ->get(route('admin.clients.users.index', $client))
            ->assertOk()
            ->getContent();

        // Active nav ends with "text-onit"; inactive uses "text-white/60 hover:text-onit".
        $this->assertMatchesRegularExpression(
            '/href="[^"]*\/admin\/users"[^>]*transition-colors text-onit"[^>]*>\s*<svg[^>]*>.*?<\/svg>\s*Portal Users/s',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/href="[^"]*\/admin\/clients"[^>]*text-white\/60 hover:text-onit"[^>]*>\s*<svg[^>]*>.*?<\/svg>\s*Clients/s',
            $html,
        );
    }
}
