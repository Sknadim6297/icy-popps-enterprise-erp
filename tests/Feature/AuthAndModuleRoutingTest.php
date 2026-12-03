<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndModuleRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_user_can_login_and_open_dashboard(): void
    {
        $user = User::factory()->create([
            'email' => 'owner@icypopps.local',
            'password' => 'password',
        ]);

        $this->post('/login', [
            'email' => 'owner@icypopps.local',
            'password' => 'password',
        ])->assertRedirect('/');

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('ICY POPPS ERP', false)
            ->assertSee('Admin &amp; Business', false);
    }

    public function test_module_routes_render_shell(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/modules/supplier-purchase')
            ->assertOk()
            ->assertSee('window.ERP_INITIAL_MODULE = "mod2"', false)
            ->assertSee('Supplier &amp; Purchase', false);
    }

    public function test_invalid_module_returns_404(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/modules/does-not-exist')
            ->assertNotFound();
    }

    public function test_logout_invalidates_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/login');

        $this->assertGuest();
    }
}
