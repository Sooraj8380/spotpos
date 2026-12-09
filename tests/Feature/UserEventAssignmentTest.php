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
        $showResponse->assertDontSee('Printed');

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
        $assignResponse->assertSee('Assigned City Event (Stall Handler Scope)');
        $assignResponse->assertSee('userEventSearchInput', false);
        $assignResponse->assertSee('userEventStatusFilter', false);
        $assignResponse->assertSee('userEventsPaginationWrap', false);
        $assignResponse->assertDontSee('selectAllUserEventsBtn', false);
        $assignResponse->assertSee('clearAllUserEventsBtn', false);
        $assignResponse->assertSee($event->name);
        $assignResponse->assertSee('name="event_id"', false);
        $assignResponse->assertDontSee('name="event_ids[]"', false);
    }

    public function test_assign_page_allows_only_one_stall_and_user_edit_preserves_assignment(): void
    {
        $admin = $this->createSuperAdmin();
        $staff = $this->createStallHandler();
        $eventA = $this->createEvent('EVT-A1', 'AITHIHA', 'Trivandrum');
        $eventB = $this->createEvent('EVT-B2', 'Bengaluru Coffee Pop-up', 'Bengaluru');
        $eventC = $this->createEvent('EVT-C3', 'Kochi Food Carnival', 'Kochi');

        // Assigning more than one event at a time is rejected.
        $multiResponse = $this->actingAs($admin)->patch(route('admin.users.assign-events', $staff), [
            'event_ids' => [$eventA->id, $eventB->id],
        ]);
        $multiResponse->assertSessionHasErrors('event_ids');

        // Assigning one event works cleanly.
        $assignResponse = $this->actingAs($admin)->patch(route('admin.users.assign-events', $staff), [
            'event_id' => $eventA->id,
        ]);
        $assignResponse->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('event_user', [
            'user_id' => $staff->id,
            'event_id' => $eventA->id,
            'is_active' => 1,
        ]);

        // Editing account details on the Edit page must not wipe out assigned event.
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

        // Reassigning to event C marks A inactive (history preserved) and activates C.
        $reassignResponse = $this->actingAs($admin)->patch(route('admin.users.assign-events', $staff), [
            '_redirect_to' => 'show',
            'event_id' => $eventC->id,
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

        // Clearing assignment unassigns event C (preserving history).
        $clearResponse = $this->actingAs($admin)->patch(route('admin.users.assign-events', $staff), [
            'event_id' => '',
        ]);
        $clearResponse->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseHas('event_user', [
            'user_id' => $staff->id,
            'event_id' => $eventC->id,
            'is_active' => 0,
        ]);
    }

    public function test_create_and_edit_pages_render_enhanced_sections_and_save_users(): void
    {
        $admin = $this->createSuperAdmin();
        $event = $this->createEvent('EVT-UI1', 'Chennai Pop-Up', 'Chennai');

        $createResponse = $this->actingAs($admin)->get(route('admin.users.create'));
        $createResponse->assertOk();
        $createResponse->assertSee('Account Details');
        $createResponse->assertSee('Role &amp; Account Status', false);
        $createResponse->assertSee('Password Security Requirements');
        $createResponse->assertDontSee('Account Overview');

        $storeResponse = $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'New Handler',
            'email' => 'newhandler@example.com',
            'phone' => '+91 9876543210',
            'role' => User::ROLE_STAFF,
            'is_active' => '1',
            'password' => 'UltraSecure#2026!',
            'password_confirmation' => 'UltraSecure#2026!',
        ]);
        $storeResponse->assertRedirect(route('admin.users.index'));

        $created = User::where('email', 'newhandler@example.com')->firstOrFail();

        $editResponse = $this->actingAs($admin)->get(route('admin.users.edit', $created));
        $editResponse->assertOk();
        $editResponse->assertSee('Account Details');
        $editResponse->assertSee('Role &amp; Account Status', false);
        $editResponse->assertDontSee('Account Overview');
        $editResponse->assertDontSee('name="event_ids[]"', false);

        $updateResponse = $this->actingAs($admin)->put(route('admin.users.update', $created), [
            'name' => 'Updated Name',
            'email' => 'newhandler@example.com',
            'phone' => '+91 9988776655',
            'role' => User::ROLE_MANAGER,
            'is_active' => '1',
        ]);
        $updateResponse->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseHas('users', [
            'id' => $created->id,
            'name' => 'Updated Name',
            'role' => User::ROLE_MANAGER,
        ]);

        // Editing a Super Admin hides Access Role and Active/Inactive status controls, keeping role=admin & is_active=1.
        $superEditResponse = $this->actingAs($admin)->get(route('admin.users.edit', $admin));
        $superEditResponse->assertOk();
        $superEditResponse->assertDontSee('id="userRoleOptions"', false);
        $superEditResponse->assertDontSee('Access Role');
        $superEditResponse->assertDontSee('id="accountStatusSection"', false);
        $superEditResponse->assertDontSee('Account Active');
        $superEditResponse->assertSee('<input type="hidden" name="role" value="admin">', false);
        $superEditResponse->assertSee('<input type="hidden" name="is_active" value="1">', false);
    }
}
