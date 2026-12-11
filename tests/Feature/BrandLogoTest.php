<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Brand artwork contract: the user logo on the sign-in screen and every
 * user-facing panel, the ADMIN lockup inside the admin panel.
 */
class BrandLogoTest extends TestCase
{
    use RefreshDatabase;

    private const USER_LOGO = 'img/brand/joshexch.png';

    private const ADMIN_LOGO = 'img/brand/admin-logo.png';

    protected function setUp(): void
    {
        parent::setUp();

        Setting::flushCache();
    }

    public function test_the_brand_assets_are_published(): void
    {
        foreach (['joshexch.png', 'admin-logo.png', 'favicon.png'] as $file) {
            $this->assertFileExists(public_path('img/brand/'.$file));
        }
    }

    public function test_the_sign_in_screen_uses_the_user_logo(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee(self::USER_LOGO, false)
            ->assertDontSee(self::ADMIN_LOGO, false);
    }

    public function test_the_registration_screen_uses_the_user_logo(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee(self::USER_LOGO, false);
    }

    public function test_the_client_panel_uses_the_user_logo(): void
    {
        $this->actingAs($this->user('client'))
            ->get('/dashboard')
            ->assertOk()
            ->assertSee(self::USER_LOGO, false)
            ->assertDontSee(self::ADMIN_LOGO, false);
    }

    public function test_the_agent_panel_uses_the_user_logo(): void
    {
        $this->actingAs($this->user('agent'))
            ->get('/agent/matches')
            ->assertOk()
            ->assertSee(self::USER_LOGO, false)
            ->assertDontSee(self::ADMIN_LOGO, false);
    }

    public function test_the_admin_panel_uses_the_admin_logo(): void
    {
        $this->actingAs($this->user('admin'))
            ->get('/admin/matches')
            ->assertOk()
            ->assertSee(self::ADMIN_LOGO, false)
            ->assertDontSee(self::USER_LOGO, false);
    }

    public function test_the_storefront_sends_guests_to_the_branded_sign_in(): void
    {
        // The storefront is login-gated, so a guest lands on the branded login.
        $this->get('/')->assertRedirect('/login');
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => 'Logo Viewer',
            'username' => 'logo'.random_int(1000, 9999),
            'email' => 'logo'.random_int(1000, 9999).'@example.test',
            'password' => 'Password@123',
            'role' => $role,
            'status' => 'active',
            'balance' => 1000,
        ]);
    }
}
