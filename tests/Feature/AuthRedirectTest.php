<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * After sign-in every role must land in its own panel.
 *
 * Regression: a guest who opened the storefront first left "/" as the intended
 * URL, so an admin was dropped on the public website instead of /admin.
 */
class AuthRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushCache();
    }

    public function test_admin_lands_in_the_admin_panel_even_when_the_storefront_was_intended(): void
    {
        $this->user('admin', 'boss');

        // The storefront is login-gated, so this records "/" as the intended URL.
        $this->get('/')->assertRedirect('/login');

        $this->post('/login', ['username' => 'boss', 'password' => 'Password@123'])
            ->assertRedirect('/admin');
    }

    public function test_admin_keeps_an_intended_admin_url(): void
    {
        $this->user('admin', 'boss');

        $this->get('/admin/matches')->assertRedirect('/login');

        $this->post('/login', ['username' => 'boss', 'password' => 'Password@123'])
            ->assertRedirect('/admin/matches');
    }

    public function test_agent_lands_in_the_agent_panel(): void
    {
        $this->user('agent', 'agentx');

        $this->get('/')->assertRedirect('/login');

        $this->post('/login', ['username' => 'agentx', 'password' => 'Password@123'])
            ->assertRedirect('/agent');
    }

    public function test_client_lands_on_the_client_dashboard(): void
    {
        $this->user('client', 'player1');

        $this->get('/')->assertRedirect('/login');

        $this->post('/login', ['username' => 'player1', 'password' => 'Password@123'])
            ->assertRedirect('/dashboard');
    }

    public function test_a_client_cannot_be_sent_into_the_admin_panel_by_an_intended_url(): void
    {
        $this->user('client', 'player2');

        $this->get('/admin/matches')->assertRedirect('/login');

        $this->post('/login', ['username' => 'player2', 'password' => 'Password@123'])
            ->assertRedirect('/dashboard');
    }

    private function user(string $role, string $username): User
    {
        return User::create([
            'name' => ucfirst($role).' User',
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => Hash::make('Password@123'),
            'role' => $role,
            'status' => 'active',
            'balance' => 1000,
        ]);
    }
}
