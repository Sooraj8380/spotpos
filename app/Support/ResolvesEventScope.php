<?php

namespace App\Support;

use App\Models\Event;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

trait ResolvesEventScope
{
    protected function currentAdminUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    protected function isStallHandler(): bool
    {
        return $this->currentAdminUser()->isStallHandler();
    }

    /**
     * Returns the single scoped event ID for the current request:
     * - For Stall Handlers: ALWAYS resolves to one of their assigned events (or 0 if none assigned).
     *   Attempting to request an unassigned event or "all" aborts with 403.
     * - For Super Admins: returns the requested numeric event_id, or null for all events.
     */
    protected function resolveScopedEventId(Request $request, bool $preferActiveForHandler = false): ?int
    {
        $user = $this->currentAdminUser();
        $rawEventId = trim((string) $request->query('event_id', ''));

        if ($user->isSuperAdmin()) {
            return ctype_digit($rawEventId) ? (int) $rawEventId : null;
        }

        $accessibleIds = $user->accessibleEventIds(false);

        if ($rawEventId !== '') {
            if (! ctype_digit($rawEventId) || ! in_array((int) $rawEventId, $accessibleIds, true)) {
                abort(403, 'You are not authorized to access data for this event/city.');
            }

            $chosenId = (int) $rawEventId;
            $request->session()->put('active_stall_event_id', $chosenId);

            return $chosenId;
        }

        $sessionEventId = (int) $request->session()->get('active_stall_event_id', 0);
        if ($sessionEventId > 0 && in_array($sessionEventId, $accessibleIds, true)) {
            return $sessionEventId;
        }

        $activeIds = $user->accessibleEventIds(true);
        $fallbackId = $activeIds[0] ?? ($preferActiveForHandler ? null : ($accessibleIds[0] ?? null));

        if ($fallbackId !== null) {
            $request->session()->put('active_stall_event_id', $fallbackId);

            return $fallbackId;
        }

        // Impossible event ID ensures empty result sets if no event is currently assigned.
        return 0;
    }

    /**
     * Resolve event filter string for list screens ('', 'general', or numeric ID).
     * Stall Handlers are strictly locked to a numeric assigned event ID (never '' or 'general').
     */
    protected function resolveEventFilterString(Request $request): string
    {
        if (! $this->isStallHandler()) {
            $raw = trim((string) $request->query('event_id', ''));
            if ($raw === 'general' || ctype_digit($raw)) {
                return $raw;
            }

            return '';
        }

        return (string) $this->resolveScopedEventId($request);
    }

    /**
     * Abort with 403 if a Stall Handler attempts to access a record from another/no event.
     */
    protected function authorizeResourceEvent(?int $resourceEventId): void
    {
        $user = $this->currentAdminUser();

        if ($user->isSuperAdmin()) {
            return;
        }

        if (! $user->canAccessEvent($resourceEventId)) {
            abort(403, 'You are not authorized to access orders or tokens from another city/event.');
        }
    }

    /**
     * List of events the current user can select in dropdowns / switchers.
     */
    protected function availableEventsForCurrentUser(bool $activeOnly = false): Collection
    {
        $user = $this->currentAdminUser();

        if ($user->isSuperAdmin()) {
            return Event::query()
                ->when($activeOnly, fn ($q) => $q->where('is_active', true))
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'place', 'is_active']);
        }

        return $user->events()
            ->wherePivot('is_active', true)
            ->when($activeOnly, fn ($q) => $q->where('events.is_active', true))
            ->orderByDesc('events.is_active')
            ->orderBy('events.name')
            ->get(['events.id', 'events.name', 'events.code', 'events.place', 'events.is_active']);
    }

    /**
     * Events shown in filter dropdowns on Orders, Tokens, Payments, and Analytics screens:
     * - Super Admins: all events.
     * - Stall Handlers: ONLY the currently selected/active stall in their session.
     */
    protected function filterEventsForCurrentUser(Request $request): Collection
    {
        if (! $this->isStallHandler()) {
            return $this->availableEventsForCurrentUser(false);
        }

        $selectedEventId = $this->resolveScopedEventId($request);
        if (! $selectedEventId) {
            return collect();
        }

        return $this->currentAdminUser()->events()
            ->wherePivot('is_active', true)
            ->where('events.id', $selectedEventId)
            ->get(['events.id', 'events.name', 'events.code', 'events.place', 'events.is_active']);
    }
}
