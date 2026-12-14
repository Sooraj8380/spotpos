<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\PrinterJob;
use App\Models\Token;
use App\Services\ThermalPrinterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StallPrintAgentController extends Controller
{
    public function queue(Request $request): JsonResponse
    {
        if ($this->extractProvidedKey($request) === '') {
            abort(403, 'Unauthorized stall print agent key.');
        }

        $eventCode = trim((string) $request->query('event', ''));
        if ($eventCode === '') {
            return response()->json(['message' => 'Event code is required.'], 422);
        }

        $event = Event::query()->where('code', $eventCode)->first();
        $this->authorizeAgentForEvent($request, $event);

        $this->recordHeartbeat($event->id, $request->ip());

        $recentCutoff = now()->subHours(24);
        $staleClaimCutoff = now()->subSeconds(45);

        $claimed = DB::transaction(function () use ($event, $recentCutoff, $staleClaimCutoff) {
            $jobs = PrinterJob::query()
                ->with(['token', 'order'])
                ->where('event_id', $event->id)
                ->where('dispatch_mode', PrinterJob::DISPATCH_SPOT_PULL)
                ->where(function ($q) use ($recentCutoff, $staleClaimCutoff): void {
                    $q->where(function ($pendingQ) use ($recentCutoff): void {
                        $pendingQ->where('status', PrinterJob::STATUS_PENDING)
                            ->where('updated_at', '>=', $recentCutoff);
                    })->orWhere(function ($staleQ) use ($staleClaimCutoff): void {
                        $staleQ->where('status', PrinterJob::STATUS_PRINTING)
                            ->whereNotNull('claimed_at')
                            ->where('claimed_at', '<=', $staleClaimCutoff)
                            ->where('attempts', '<', 3);
                    });
                })
                ->orderBy('id')
                ->limit(5)
                ->lockForUpdate()
                ->get();

            foreach ($jobs as $job) {
                $isReclaim = $job->status === PrinterJob::STATUS_PRINTING;
                $job->update([
                    'status' => PrinterJob::STATUS_PRINTING,
                    'claimed_at' => now(),
                    'attempts' => $isReclaim ? ((int) $job->attempts + 1) : max(1, (int) $job->attempts),
                ]);
            }

            return $jobs;
        });

        $baseRequestUrl = rtrim(url('/'), '/');

        $payload = $claimed->map(function (PrinterJob $job) use ($event, $baseRequestUrl): array {
            return [
                'id' => $job->id,
                'event_code' => $event->code,
                'token_number' => $job->token?->token_number,
                'order_number' => $job->order?->order_number,
                'printer_name' => (string) ($event->printer_name ?? ''),
                'paper_width' => (int) ($event->printer_paper_width ?: 80),
                'payload_base64' => base64_encode((string) $job->payload),
                'ack_url' => $baseRequestUrl . "/api/v1/stall-print/jobs/{$job->id}/ack",
            ];
        })->values();

        $testJob = Cache::pull(ThermalPrinterService::testPrintCacheKey($event->id));
        if (is_array($testJob) && ! empty($testJob['payload_base64'])) {
            $testJob['ack_url'] = $baseRequestUrl . '/api/v1/stall-print/test-ack?event=' . urlencode((string) $event->code);
            $payload->prepend($testJob);
        }

        return response()->json(['jobs' => $payload]);
    }

    public function testAck(Request $request): JsonResponse
    {
        if ($this->extractProvidedKey($request) === '') {
            abort(403, 'Unauthorized stall print agent key.');
        }

        $eventCode = trim((string) $request->query('event', ''));
        $event = $eventCode !== '' ? Event::query()->where('code', $eventCode)->first() : null;
        $this->authorizeAgentForEvent($request, $event);

        $validated = $request->validate([
            'status' => ['required', 'in:success,failed'],
            'error_message' => ['nullable', 'string', 'max:500'],
            'printer_name' => ['nullable', 'string', 'max:100'],
        ]);

        $this->recordHeartbeat(
            $event->id,
            $request->ip(),
            $validated['status'] === 'success' ? PrinterJob::STATUS_SUCCESS : PrinterJob::STATUS_FAILED,
            $validated['error_message'] ?? null,
            $validated['printer_name'] ?? null
        );

        return response()->json(['status' => 'ok']);
    }

    public function ack(Request $request, PrinterJob $printerJob): JsonResponse
    {
        $printerJob->loadMissing('event');
        $this->authorizeAgentForEvent($request, $printerJob->event);

        $validated = $request->validate([
            'status' => ['required', 'in:success,failed'],
            'error_message' => ['nullable', 'string', 'max:500'],
            'printer_name' => ['nullable', 'string', 'max:100'],
        ]);

        $updated = DB::transaction(function () use ($printerJob, $validated): PrinterJob {
            $locked = PrinterJob::query()->whereKey($printerJob->id)->lockForUpdate()->firstOrFail();
            $wasSuccess = $locked->status === PrinterJob::STATUS_SUCCESS;

            if ($validated['status'] === 'success') {
                $locked->update([
                    'printer_name' => ! empty($validated['printer_name']) ? $validated['printer_name'] : $locked->printer_name,
                    'status' => PrinterJob::STATUS_SUCCESS,
                    'printed_at' => now(),
                    'error_message' => null,
                ]);

                if (
                    ! $wasSuccess
                    && $locked->token_id
                    && in_array($locked->job_type, [PrinterJob::TYPE_TOKEN_RECEIPT, PrinterJob::TYPE_REPRINT_TOKEN], true)
                ) {
                    $token = Token::query()->find($locked->token_id);
                    if ($token) {
                        $token->increment('printed_count');
                        $token->update(['last_printed_at' => now()]);
                    }
                }
            } else {
                $locked->update([
                    'status' => PrinterJob::STATUS_FAILED,
                    'error_message' => $validated['error_message'] ?? 'Headless stall print agent failed.',
                ]);
            }

            return $locked->fresh();
        });

        if ($updated->event_id) {
            $this->recordHeartbeat(
                (int) $updated->event_id,
                $request->ip(),
                $updated->status,
                $updated->error_message,
                $updated->printer_name
            );
        }

        return response()->json([
            'status' => 'ok',
            'job' => [
                'id' => $updated->id,
                'status' => $updated->status,
            ],
        ]);
    }

    public static function heartbeatCacheKey(int $eventId): string
    {
        return "stall_print_agent_heartbeat.{$eventId}";
    }

    private function recordHeartbeat(
        int $eventId,
        ?string $ip,
        ?string $lastStatus = null,
        ?string $lastError = null,
        ?string $printerName = null
    ): void {
        $existing = Cache::get(self::heartbeatCacheKey($eventId), []);
        $payload = [
            'seen_at' => now()->toIso8601String(),
            'ip' => $ip ?: ($existing['ip'] ?? null),
            'printer_name' => $printerName ?: ($existing['printer_name'] ?? null),
            'last_status' => $lastStatus ?? ($existing['last_status'] ?? null),
            'last_error' => $lastStatus === PrinterJob::STATUS_SUCCESS ? null : ($lastError ?? ($existing['last_error'] ?? null)),
        ];

        Cache::put(self::heartbeatCacheKey($eventId), $payload, now()->addHours(24));
    }

    private function extractProvidedKey(Request $request): string
    {
        return trim((string) ($request->header('X-Stall-Print-Key') ?: $request->query('agent_key', '')));
    }

    private function authorizeAgentForEvent(Request $request, ?Event $event): void
    {
        $provided = $this->extractProvidedKey($request);
        if ($provided === '' || ! $event || ! $event->matchesPrintAgentKey($provided)) {
            abort(403, 'Unauthorized stall print agent key.');
        }
    }
}
