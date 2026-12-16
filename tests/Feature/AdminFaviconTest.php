<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminFaviconTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_and_dashboard_render_favicon_link(): void
    {
        $this->assertFileExists(public_path('user_assets/img/logo/favicon.png'));

        $loginRes = $this->get(route('admin.login'));
        $loginRes->assertOk();
        $this->assertStringContainsString(
            '<link rel="icon" type="image/png" href="' . asset('user_assets/img/logo/favicon.png') . '">',
            (string) $loginRes->getContent()
        );

        $admin = User::create([
            'name' => 'Favicon Admin',
            'email' => 'favicon-admin@example.com',
            'password' => bcrypt('Password@123'),
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        $dashboardRes = $this->actingAs($admin)->get(route('admin.dashboard'));
        $dashboardRes->assertOk();
        $this->assertStringContainsString(
            '<link rel="icon" type="image/png" href="' . asset('user_assets/img/logo/favicon.png') . '">',
            (string) $dashboardRes->getContent()
        );
    }
}
