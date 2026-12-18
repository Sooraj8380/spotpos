<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\Event;
use App\Models\Payment;
use App\Models\User;
use App\Support\AdminPasswordPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $role = (string) $request->query('role', '');
        $eventId = (string) $request->query('event_id', '');
        $status = (string) $request->query('status', '');

        $users = User::query()
            ->with(['events' => fn ($q) => $q->orderByDesc('is_active')->orderBy('name')])
            ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_STAFF])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when(array_key_exists($role, User::ADMIN_ROLES), fn ($q) => $q->where('role', $role))
            ->when(ctype_digit($eventId), function ($query) use ($eventId): void {
                $query->whereHas('events', function ($eq) use ($eventId): void {
                    $eq->where('events.id', (int) $eventId)
                        ->where('event_user.is_active', true);
                });
            })
            ->when(in_array($status, ['active', 'inactive'], true), fn ($q) => $q->where('is_active', $status === 'active'))
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 WHEN role = 'manager' THEN 1 ELSE 2 END")
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $events = Event::query()->orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'code', 'place', 'is_active']);

        return view('admin.users.index', compact('users', 'events', 'search', 'role', 'eventId', 'status'));
    }

    public function show(User $user): View
    {
        $handledEvents = $user->events()
            ->withCount('orders')
            ->withCount([
                'orders as paid_orders_count' => fn ($q) => $q->where('payment_status', Payment::STATUS_SUCCESS),
            ])
            ->withSum([
                'orders as paid_revenue' => fn ($q) => $q->where('payment_status', Payment::STATUS_SUCCESS),
            ], 'total_amount')
            ->orderByDesc('event_user.is_active')
            ->orderByDesc('event_user.assigned_at')
            ->orderByDesc('event_user.id')
            ->get();

        $activeCount = $handledEvents->filter(fn ($ev) => (bool) ($ev->pivot->is_active ?? false))->count();
        $pastCount = $handledEvents->count() - $activeCount;

        return view('admin.users.show', compact(
            'user',
            'handledEvents',
            'activeCount',
            'pastCount'
        ));
    }

    public function create(): View
    {
        $passwordPolicy = AdminPasswordPolicy::clientConfig();
        $user = new User([
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);

        return view('admin.users.create', compact('user', 'passwordPolicy'));
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $isSuperRole = in_array($validated['role'], [User::ROLE_ADMIN, User::ROLE_MANAGER], true);

        $user = DB::transaction(function () use ($validated, $isSuperRole): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'role' => $validated['role'],
                'is_admin' => $validated['role'] === User::ROLE_ADMIN,
                'is_active' => $validated['role'] === User::ROLE_ADMIN ? true : (bool) ($validated['is_active'] ?? true),
                'password' => Hash::make($validated['password']),
                'password_changed_at' => now(),
                'email_verified_at' => now(),
            ]);

            if (! $isSuperRole) {
                $this->syncAssignedEvents($user, $validated['event_ids'] ?? []);
            }

            return $user;
        });

        return redirect()->route('admin.users.index')
            ->with('success', "User '{$user->name}' created successfully.");
    }

    public function edit(User $user): View
    {
        $passwordPolicy = AdminPasswordPolicy::clientConfig();

        return view('admin.users.edit', compact('user', 'passwordPolicy'));
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();
        $isSuperRole = in_array($validated['role'], [User::ROLE_ADMIN, User::ROLE_MANAGER], true);

        if ((int) $user->id === (int) auth()->id() && ! (bool) ($validated['is_active'] ?? true)) {
            return back()->withErrors(['is_active' => 'You cannot deactivate your own logged-in account.'])->withInput();
        }

        if ((int) $user->id === (int) auth()->id() && ! $isSuperRole) {
            return back()->withErrors(['role' => 'You cannot downgrade your own logged-in Super Admin role.'])->withInput();
        }

        $shouldSyncEvents = $request->has('event_ids') || $request->boolean('_sync_events');

        DB::transaction(function () use ($user, $validated, $isSuperRole, $shouldSyncEvents): void {
            $attributes = [
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'role' => $validated['role'],
                'is_admin' => $validated['role'] === User::ROLE_ADMIN,
                'is_active' => $validated['role'] === User::ROLE_ADMIN ? true : (bool) ($validated['is_active'] ?? true),
            ];

            if (! empty($validated['password'])) {
                $attributes['password'] = Hash::make($validated['password']);
                $attributes['password_changed_at'] = now();
            }

            $user->update($attributes);

            if ($isSuperRole) {
                $this->syncAssignedEvents($user, []);
            } elseif ($shouldSyncEvents) {
                $this->syncAssignedEvents($user, $validated['event_ids'] ?? []);
            }
        });

        if ($request->input('_redirect_to') === 'show') {
            return redirect()->route('admin.users.show', $user)
                ->with('success', "User '{$user->name}' updated successfully.");
        }

        if ($request->input('_redirect_to') === 'back') {
            return back()->with('success', "User '{$user->name}' updated successfully.");
        }

        return redirect()->route('admin.users.index')
            ->with('success', "User '{$user->name}' updated successfully.");
    }

    public function assign(User $user): View|RedirectResponse
    {
        if (in_array($user->role, [User::ROLE_ADMIN, User::ROLE_MANAGER], true)) {
            return redirect()->route('admin.users.show', $user)
                ->with('error', 'Super Admins and Operations Managers already have global access to all events.');
        }

        $events = Event::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'place', 'is_active']);

        $assignedEventIds = $user->events()
            ->wherePivot('is_active', true)
            ->pluck('events.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        return view('admin.users.assign', compact('user', 'events', 'assignedEventIds'));
    }

    public function assignEvents(Request $request, User $user): RedirectResponse
    {
        if (in_array($user->role, [User::ROLE_ADMIN, User::ROLE_MANAGER], true)) {
            return back()->with('error', 'Super Admins and Operations Managers already have global access to all events.');
        }

        if ($request->has('event_id') && ! $request->has('event_ids')) {
            $singleId = $request->input('event_id');
            $request->merge([
                'event_ids' => ($singleId !== null && $singleId !== '') ? [$singleId] : [],
            ]);
        }

        $validated = $request->validate([
            'event_ids' => ['nullable', 'array'],
            'event_ids.*' => ['integer', 'exists:events,id'],
        ]);

        $targetEventIds = array_values(array_unique(array_filter(
            array_map('intval', $validated['event_ids'] ?? []),
            fn (int $id): bool => $id > 0
        )));

        $reactivated = false;

        DB::transaction(function () use ($user, $targetEventIds, &$reactivated): void {
            $this->syncAssignedEvents($user, $targetEventIds);

            if ($user->role === User::ROLE_STAFF && ! $user->is_active && $targetEventIds !== []) {
                $hasActiveEvent = Event::query()
                    ->whereIn('id', $targetEventIds)
                    ->where('is_active', true)
                    ->exists();

                if ($hasActiveEvent) {
                    $user->update(['is_active' => true]);
                    $reactivated = true;
                }
            }
        });

        $successMessage = $reactivated
            ? "Stall assignments updated for '{$user->name}' and their account has been reactivated."
            : "Stall assignments updated for '{$user->name}'.";

        if ($request->input('_redirect_to') === 'show') {
            return redirect()->route('admin.users.show', $user)
                ->with('success', $successMessage);
        }

        return redirect()->route('admin.users.index')
            ->with('success', $successMessage);
    }

    public function toggleActive(User $user): RedirectResponse
    {
        if ($user->role === User::ROLE_ADMIN) {
            return back()->with('error', 'Super Admin accounts cannot be deactivated.');
        }

        if ((int) $user->id === (int) auth()->id()) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('success', "User '{$user->name}' is now " . ($user->is_active ? 'Active' : 'Inactive') . '.');
    }

    public function unlock(User $user): RedirectResponse
    {
        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->saveQuietly();

        return back()->with('success', "Account lock cleared for '{$user->name}'.");
    }

    /**
     * Preserve historical assignments on reassignment by marking removed events inactive
     * rather than deleting their pivot rows.
     *
     * @param  array<int, int|string>  $eventIds
     */
    private function syncAssignedEvents(User $user, array $eventIds): void
    {
        $now = now();
        $targetIds = array_values(array_unique(array_filter(
            array_map('intval', $eventIds),
            fn (int $id): bool => $id > 0
        )));

        $existingPivots = DB::table('event_user')
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('event_id');

        // Mark previously active assignments that were unselected as inactive (preserve history).
        $deactivateQuery = DB::table('event_user')
            ->where('user_id', $user->id)
            ->where('is_active', true);

        if ($targetIds !== []) {
            $deactivateQuery->whereNotIn('event_id', $targetIds);
        }

        $deactivateQuery->update([
            'is_active' => false,
            'unassigned_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($targetIds as $eventId) {
            $existing = $existingPivots->get($eventId);

            if ($existing) {
                if (! (bool) $existing->is_active) {
                    DB::table('event_user')
                        ->where('id', $existing->id)
                        ->update([
                            'is_active' => true,
                            'assigned_at' => $now,
                            'unassigned_at' => null,
                            'updated_at' => $now,
                        ]);
                }
            } else {
                $user->events()->attach($eventId, [
                    'is_active' => true,
                    'assigned_at' => $now,
                    'unassigned_at' => null,
                ]);
            }
        }
    }
}
