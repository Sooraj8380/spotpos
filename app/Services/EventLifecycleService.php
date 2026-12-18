<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class EventLifecycleService
{
    /**
     * End active stall-handler assignments for a closed/inactive event while preserving history,
     * and deactivate any Stall Handler who has no remaining active assignments to active events.
     *
     * @return array{unassigned_count: int, deactivated_user_ids: array<int, int>}
     */
    public function closeAssignedHandlers(Event $event, ?CarbonInterface $closedAt = null): array
    {
        $timestamp = $closedAt ?? now();

        $affectedUserIds = DB::table('event_user')
            ->where('event_id', $event->id)
            ->where('is_active', true)
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($affectedUserIds === []) {
            return [
                'unassigned_count' => 0,
                'deactivated_user_ids' => [],
            ];
        }

        $unassignedCount = DB::table('event_user')
            ->where('event_id', $event->id)
            ->where('is_active', true)
            ->update([
                'is_active' => false,
                'unassigned_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

        $userIdsToDeactivate = User::query()
            ->whereIn('id', $affectedUserIds)
            ->where('role', User::ROLE_STAFF)
            ->where('is_admin', false)
            ->where('is_active', true)
            ->whereDoesntHave('events', function ($query): void {
                $query->where('event_user.is_active', true)
                    ->where('events.is_active', true);
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        if ($userIdsToDeactivate !== []) {
            User::query()
                ->whereIn('id', $userIdsToDeactivate)
                ->update([
                    'is_active' => false,
                    'updated_at' => $timestamp,
                ]);
        }

        return [
            'unassigned_count' => (int) $unassignedCount,
            'deactivated_user_ids' => $userIdsToDeactivate,
        ];
    }

    /**
     * Build a human-readable summary suffix when handlers are unassigned/deactivated on closure.
     *
     * @param  array{unassigned_count: int, deactivated_user_ids: array<int, int>}  $result
     */
    public function formatClosureSummary(array $result): string
    {
        $unassigned = (int) ($result['unassigned_count'] ?? 0);
        $deactivated = count($result['deactivated_user_ids'] ?? []);

        if ($unassigned === 0 && $deactivated === 0) {
            return '';
        }

        $parts = [];
        if ($unassigned > 0) {
            $parts[] = "{$unassigned} handler assignment(s) moved to history";
        }
        if ($deactivated > 0) {
            $parts[] = "{$deactivated} handler account(s) with no other active events deactivated";
        }

        return ' ' . ucfirst(implode(' and ', $parts)) . '.';
    }
}
