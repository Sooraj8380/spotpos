<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EventClosureHandlerLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_closing_event_moves_single_event_handler_to_history_and_deactivates_user(): void
    {
        $admin = $this->createSuperAdmin();
        $event = $this->createEvent('EVT-KOCHI01', 'Kochi Food Carnival', 'Kochi');
        $handler = $this->createStallHandler('sooraj@example.com', 'Sooraj Suresh');

        $handler->events()->attach($event->id, [
            'is_active' => true,
            'assigned_at' => now()->subDays(2),
        ]);

        $response = $this->actingAs($admin)
            ->patch(route('admin.events.toggle-active', $event));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $event->refresh();
        $handler->refresh();

        $this->assertFalse($event->is_active);
        $this->assertNotNull($event->ended_at);
        $this->assertFalse($handler->is_active);

        $pivot = DB::table('event_user')
            ->where('event_id', $event->id)
            ->where('user_id', $handler->id)
            ->first();

        $this->assertNotNull($pivot);
        $this->assertFalse((bool) $pivot->is_active);
        $this->assertNotNull($pivot->unassigned_at);

        // User details page still shows preserved history
        $showResponse = $this->actingAs($admin)->get(route('admin.users.show', $handler));
        $showResponse->assertOk();
        $showResponse->assertSee('Kochi Food Carnival', false);
        $showResponse->assertSee('Previously Handled', false);
        $showResponse->assertSee('Event Ended', false);
        $showResponse->assertSee('Not Assigned', false);

        // Log out admin first, then verify deactivated handler cannot log in or access stall routes
        $this->post(route('admin.logout'));

        $loginResponse = $this->post(route('admin.login.submit'), [
            'email' => $handler->email,
            'password' => 'SecretPass123!',
        ]);
        $loginResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $stallResponse = $this->actingAs($handler)->get(route('admin.stall.counter'));
        $stallResponse->assertRedirect(route('admin.login'));
    }

    public function test_closing_one_event_keeps_multi_event_handler_active_until_last_active_event_closes(): void
    {
        $admin = $this->createSuperAdmin();
        $kochi = $this->createEvent('EVT-KOCHI02', 'Kochi Food Carnival', 'Kochi');
        $bengaluru = $this->createEvent('EVT-BLR0001', 'Bengaluru Coffee Pop-up', 'Bengaluru');
        $handler = $this->createStallHandler('multi@example.com', 'Sooraj Suresh');

        $handler->events()->attach($kochi->id, [
            'is_active' => true,
            'assigned_at' => now()->subDays(3),
        ]);
        $handler->events()->attach($bengaluru->id, [
            'is_active' => true,
            'assigned_at' => now()->subDays(2),
        ]);

        // Close first event: Kochi
        $this->actingAs($admin)
            ->patch(route('admin.events.toggle-active', $kochi))
            ->assertRedirect();

        $handler->refresh();
        $this->assertTrue($handler->is_active);
        $this->assertSame([$bengaluru->id], $handler->accessibleEventIds(false));

        $kochiPivot = DB::table('event_user')
            ->where('event_id', $kochi->id)
            ->where('user_id', $handler->id)
            ->first();
        $blrPivot = DB::table('event_user')
            ->where('event_id', $bengaluru->id)
            ->where('user_id', $handler->id)
            ->first();

        $this->assertFalse((bool) $kochiPivot->is_active);
        $this->assertNotNull($kochiPivot->unassigned_at);
        $this->assertTrue((bool) $blrPivot->is_active);
        $this->assertNull($blrPivot->unassigned_at);

        // Handler details page shows Bengaluru as Current Stall and Kochi as Previously Handled
        $showResponse = $this->actingAs($admin)->get(route('admin.users.show', $handler));
        $showResponse->assertOk();
        $showResponse->assertSee('Currently Assigned', false);
        $showResponse->assertSee('Previously Handled', false);

        // Close second (last active) event: Bengaluru
        $this->actingAs($admin)
            ->patch(route('admin.events.toggle-active', $bengaluru))
            ->assertRedirect();

        $handler->refresh();
        $this->assertFalse($handler->is_active);
        $this->assertSame([], $handler->accessibleEventIds(false));
    }

    public function test_closing_event_via_edit_update_also_ends_assignments_and_deactivates_handler(): void
    {
        $admin = $this->createSuperAdmin();
        $event = $this->createEvent('EVT-EDIT01', 'Trivandrum Expo', 'Trivandrum');
        $handler = $this->createStallHandler('edit.handler@example.com', 'Edit Handler');

        $handler->events()->attach($event->id, [
            'is_active' => true,
            'assigned_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($admin)->put(route('admin.events.update', $event), [
            'name' => $event->name,
            'place' => $event->place,
            'address' => $event->address,
            'phone_number' => $event->phone_number,
            'printer_mode' => Event::PRINTER_MODE_AUTO,
            'printer_port' => 9100,
            'printer_paper_width' => 80,
            'is_active' => 0,
        ]);

        $response->assertRedirect(route('admin.events.index'));

        $event->refresh();
        $handler->refresh();

        $this->assertFalse($event->is_active);
        $this->assertFalse($handler->is_active);

        $pivot = DB::table('event_user')
            ->where('event_id', $event->id)
            ->where('user_id', $handler->id)
            ->first();

        $this->assertFalse((bool) $pivot->is_active);
        $this->assertNotNull($pivot->unassigned_at);
    }

    public function test_reopening_event_does_not_auto_reassign_and_new_assignment_reactivates_handler(): void
    {
        $admin = $this->createSuperAdmin();
        $manager = $this->createManager();
        $oldEvent = $this->createEvent('EVT-OLD001', 'Old Carnival', 'Kochi');
        $newEvent = $this->createEvent('EVT-NEW001', 'New Carnival', 'Calicut');
        $handler = $this->createStallHandler('reassign@example.com', 'Reassign Handler');

        // Attach both handler and manager to verify manager is never deactivated
        $oldEvent->users()->attach($handler->id, ['is_active' => true, 'assigned_at' => now()->subDays(5)]);
        $oldEvent->users()->attach($manager->id, ['is_active' => true, 'assigned_at' => now()->subDays(5)]);

        $this->actingAs($admin)->patch(route('admin.events.toggle-active', $oldEvent));

        $handler->refresh();
        $manager->refresh();
        $this->assertFalse($handler->is_active);
        $this->assertTrue($manager->is_active);

        // Reopening oldEvent should not silently re-activate or re-assign the handler
        $this->actingAs($admin)->patch(route('admin.events.toggle-active', $oldEvent));
        $handler->refresh();
        $this->assertFalse($handler->is_active);
        $this->assertSame([], $handler->accessibleEventIds(false));

        // Assigning handler to an active event reactivates them while preserving old history
        $assignResponse = $this->actingAs($admin)->patch(route('admin.users.assign-events', $handler), [
            'event_ids' => [$newEvent->id],
            '_redirect_to' => 'show',
        ]);

        $assignResponse->assertRedirect(route('admin.users.show', $handler));

        $handler->refresh();
        $this->assertTrue($handler->is_active);
        $this->assertSame([$newEvent->id], $handler->accessibleEventIds(false));

        $oldPivot = DB::table('event_user')
            ->where('event_id', $oldEvent->id)
            ->where('user_id', $handler->id)
            ->first();
        $this->assertNotNull($oldPivot);
        $this->assertFalse((bool) $oldPivot->is_active);
    }

    private function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'Shop Administrator',
            'email' => 'admin@example.com',
            'password' => Hash::make('SecretPass123!'),
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);
    }

    private function createManager(): User
    {
        return User::create([
            'name' => 'Ops Manager',
            'email' => 'manager@example.com',
            'password' => Hash::make('SecretPass123!'),
            'role' => User::ROLE_MANAGER,
            'is_admin' => false,
            'is_active' => true,
        ]);
    }

    private function createStallHandler(string $email, string $name): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('SecretPass123!'),
            'role' => User::ROLE_STAFF,
            'is_admin' => false,
            'is_active' => true,
        ]);
    }

    private function createEvent(string $code, string $name, string $place): Event
    {
        return Event::create([
            'code' => $code,
            'token_prefix' => 'TKN',
            'name' => $name,
            'place' => $place,
            'address' => '123 Main Street',
            'phone_number' => '9876543210',
            'qr_payload' => 'https://example.test/shop/' . $code,
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_AUTO,
            'printer_port' => 9100,
            'printer_paper_width' => 80,
            'printer_auto_print' => true,
        ]);
    }
}
