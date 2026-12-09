<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserEventAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin@example.com',
            'password' => 'StrongPass@123',
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);
    }

    private function createStallHandler(string $email = 'handler@example.com'): User
    {
        return User::create([
            'name' => 'Stall Handler',
            'email' => $email,
            'password' => 'StrongPass@123',
            'role' => User::ROLE_STAFF,
            'is_admin' => false,
            'is_active' => true,
        ]);
    }

    private function createEvent(string $code, string $name, string $place): Event
    {
        return Event::create([
            'code' => $code,
            'name' => $name,
            'place' => $place,
            'address' => 'Main Venue',
            'phone_number' => '9876543210',
            'qr_payload' => route('shop.index', ['event' => $code]),
            'is_active' => true,
        ]);
    }

    public function test_user_pages_render_as_separate_pages_without_modals_or_inline_assignment(): void
    {
        $admin = $this->createSuperAdmin();
        $staff = $this->createStallHandler();
        $event = $this->createEvent('EVT-1001', 'Kochi Food Carnival', 'Kochi');

        $indexResponse = $this->actingAs($admin)->get(route('admin.users.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee(route('admin.users.create'), false);
        $indexResponse->assertSee(route('admin.users.show', $staff), false);
        $indexResponse->assertSee(route('admin.users.edit', $staff), false);
        $indexResponse->assertSee(route('admin.users.assign', $staff), false);
        $indexResponse->assertDontSee('id="editUserModal"', false);
        $indexResponse->assertDontSee('id="assignEventsModal"', false);

        $showResponse = $this->actingAs($admin)->get(route('admin.users.show', $staff));
        $showResponse->assertOk();
        $showResponse->assertSee(route('admin.users.edit', [$staff, 'redirect' => 'show']), false);
        $showResponse->assertSee(route('admin.users.assign', [$staff, 'redirect' => 'show']), false);
        $showResponse->assertDontSee('id="editUserModal"', false);
        $showResponse->assertDontSee('id="assignEventsModal"', false);

        $createResponse = $this->actingAs($admin)->get(route('admin.users.create'));
        $createResponse->assertOk();
        $createResponse->assertSee('Account Details');
        $createResponse->assertDontSee('Assigned City Events (Stall Handler Scope)');
        $createResponse->assertDontSee('name="event_ids[]"', false);

        $editResponse = $this->actingAs($admin)->get(route('admin.users.edit', $staff));
        $editResponse->assertOk();
        $editResponse->assertSee('Account Details');
        $editResponse->assertDontSee('Assigned City Events (Stall Handler Scope)');
        $editResponse->assertDontSee('name="event_ids[]"', false);

        $assignResponse = $this->actingAs($admin)->get(route('admin.users.assign', $staff));
        $assignResponse->assertOk();
        $assignResponse->assertSee('Assigned City Events (Stall Handler Scope)');
        $assignResponse->assertSee('userEventSearchInput', false);
        $assignResponse->assertSee('selectAllUserEventsBtn', false);
        $assignResponse->assertSee('clearAllUserEventsBtn', false);
        $assignResponse->assertSee($event->name);
        $assignResponse->assertSee('name="event_ids[]"', false);
    }

    public function test_assign_page_supports_multiple_events_and_user_edit_preserves_assignments(): void
    {
        $admin = $this->createSuperAdmin();
        $staff = $this->createStallHandler();
        $eventA = $this->createEvent('EVT-A1', 'AITHIHA', 'Trivandrum');
        $eventB = $this->createEvent('EVT-B2', 'Bengaluru Coffee Pop-up', 'Bengaluru');
        $eventC = $this->createEvent('EVT-C3', 'Kochi Food Carnival', 'Kochi');

        $assignResponse = $this->actingAs($admin)->patch(route('admin.users.assign-events', $staff), [
            'event_ids' => [$eventA->id, $eventB->id],
        ]);
        $assignResponse->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('event_user', [
            'user_id' => $staff->id,
            'event_id' => $eventA->id,
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('event_user', [
            'user_id' => $staff->id,
            'event_id' => $eventB->id,
            'is_active' => 1,
        ]);

        // Editing account details on the Edit page must not wipe out assigned events.
        $editResponse = $this->actingAs($admin)->put(route('admin.users.update', $staff), [
            'name' => 'Updated Handler',
            'email' => $staff->email,
            'phone' => '+91 9876543210',
            'role' => User::ROLE_STAFF,
            'is_active' => '1',
        ]);
        $editResponse->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('event_user', [
            'user_id' => $staff->id,
            'event_id' => $eventA->id,
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('event_user', [
            'user_id' => $staff->id,
            'event_id' => $eventB->id,
            'is_active' => 1,
        ]);

        // Reassigning to event C marks A and B inactive (history preserved) and activates C.
        $reassignResponse = $this->actingAs($admin)->patch(route('admin.users.assign-events', $staff), [
            '_redirect_to' => 'show',
            'event_ids' => [$eventC->id],
        ]);
        $reassignResponse->assertRedirect(route('admin.users.show', $staff));

        $this->assertDatabaseHas('event_user', [
            'user_id' => $staff->id,
            'event_id' => $eventA->id,
            'is_active' => 0,
        ]);
        $this->assertDatabaseHas('event_user', [
            'user_id' => $staff->id,
            'event_id' => $eventC->id,
            'is_active' => 1,
        ]);
    }
}
