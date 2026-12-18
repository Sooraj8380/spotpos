<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AnalyticsAccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_sees_analytics_sidebar_links_and_can_access_analytics_routes(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN, true, 'super@example.com');
        $event = $this->createEvent();

        $dashboard = $this->actingAs($admin)->get(route('admin.dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('Analytics &amp; System', false);
        $dashboard->assertSee('Order Analytics', false);
        $dashboard->assertSee('Sales Analytics', false);
        $dashboard->assertSee(route('admin.analytics.orders'), false);
        $dashboard->assertSee(route('admin.analytics.sales'), false);

        $eventShow = $this->actingAs($admin)->get(route('admin.events.show', $event));
        $eventShow->assertOk();
        $eventShow->assertSee(route('admin.events.order-analytics', $event), false);
        $eventShow->assertSee(route('admin.events.sales-analytics', $event), false);

        $this->actingAs($admin)->get(route('admin.analytics.orders'))->assertOk();
        $this->actingAs($admin)->get(route('admin.analytics.sales'))->assertOk();
        $this->actingAs($admin)->get(route('admin.analytics.sales.export'))->assertOk();
        $this->actingAs($admin)->get(route('admin.events.order-analytics', $event))->assertOk();
        $this->actingAs($admin)->get(route('admin.events.sales-analytics', $event))->assertOk();
    }

    public function test_manager_cannot_see_analytics_links_or_access_analytics_routes(): void
    {
        $manager = $this->createUser(User::ROLE_MANAGER, false, 'manager@example.com');
        $event = $this->createEvent();

        $dashboard = $this->actingAs($manager)->get(route('admin.dashboard'));
        $dashboard->assertOk();
        $dashboard->assertDontSee('Analytics &amp; System', false);
        $dashboard->assertDontSee('<span>Order Analytics</span>', false);
        $dashboard->assertDontSee('<span>Sales Analytics</span>', false);
        $dashboard->assertDontSee('Sales Report', false);
        $dashboard->assertDontSee(route('admin.analytics.orders'), false);
        $dashboard->assertDontSee(route('admin.analytics.sales'), false);
        $dashboard->assertSee('>System</div>', false);

        $eventShow = $this->actingAs($manager)->get(route('admin.events.show', $event));
        $eventShow->assertOk();
        $eventShow->assertDontSee(route('admin.events.order-analytics', $event), false);
        $eventShow->assertDontSee(route('admin.events.sales-analytics', $event), false);

        $this->actingAs($manager)->get(route('admin.analytics.orders'))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.analytics.sales'))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.analytics.sales.export'))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.events.order-analytics', $event))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.events.sales-analytics', $event))->assertForbidden();
    }

    public function test_stall_handler_cannot_see_analytics_links_or_access_analytics_routes(): void
    {
        $handler = $this->createUser(User::ROLE_STAFF, false, 'staff@example.com');
        $event = $this->createEvent();
        $handler->events()->attach($event->id, ['is_active' => true, 'assigned_at' => now()]);

        $counter = $this->actingAs($handler)->get(route('admin.stall.counter'));
        $counter->assertOk();
        $counter->assertDontSee('Analytics &amp; System', false);
        $counter->assertDontSee('Order Analytics', false);
        $counter->assertDontSee('Sales Analytics', false);
        $counter->assertDontSee('Sales Report', false);
        $counter->assertDontSee(route('admin.analytics.orders'), false);
        $counter->assertDontSee(route('admin.analytics.sales'), false);

        $this->actingAs($handler)->get(route('admin.analytics.orders'))->assertForbidden();
        $this->actingAs($handler)->get(route('admin.analytics.sales'))->assertForbidden();
        $this->actingAs($handler)->get(route('admin.analytics.sales.export'))->assertForbidden();
        $this->actingAs($handler)->get(route('admin.events.order-analytics', $event))->assertForbidden();
        $this->actingAs($handler)->get(route('admin.events.sales-analytics', $event))->assertForbidden();
    }

    private function createUser(string $role, bool $isAdmin, string $email): User
    {
        return User::create([
            'name' => 'Test ' . ucfirst($role),
            'email' => $email,
            'password' => Hash::make('SecretPass123!'),
            'role' => $role,
            'is_admin' => $isAdmin,
            'is_active' => true,
        ]);
    }

    private function createEvent(): Event
    {
        return Event::create([
            'code' => 'EVT-ANL001',
            'token_prefix' => 'TKN',
            'name' => 'Analytics Test Event',
            'place' => 'Kochi',
            'address' => '123 Main Street',
            'phone_number' => '9876543210',
            'qr_payload' => 'https://example.test/shop/EVT-ANL001',
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_AUTO,
            'printer_port' => 9100,
            'printer_paper_width' => 80,
            'printer_auto_print' => true,
        ]);
    }
}
