<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('printer_jobs', function (Blueprint $table): void {
            $table->foreignId('event_id')
                ->nullable()
                ->after('token_id')
                ->constrained('events')
                ->nullOnDelete();

            $table->string('dispatch_mode', 30)
                ->default('server')
                ->after('printer_connection')
                ->index();

            $table->timestamp('claimed_at')
                ->nullable()
                ->after('printed_at');
        });

        DB::table('printer_jobs')
            ->select(['id', 'order_id'])
            ->orderBy('id')
            ->chunkById(200, function ($jobs): void {
                $orderIds = $jobs->pluck('order_id')->unique()->filter()->values();
                if ($orderIds->isEmpty()) {
                    return;
                }

                $orderEvents = DB::table('orders')
                    ->whereIn('id', $orderIds)
                    ->pluck('event_id', 'id');

                foreach ($jobs as $job) {
                    $eventId = $orderEvents[$job->order_id] ?? null;
                    if ($eventId) {
                        DB::table('printer_jobs')
                            ->where('id', $job->id)
                            ->update(['event_id' => $eventId]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('printer_jobs', function (Blueprint $table): void {
            $table->dropColumn(['dispatch_mode', 'claimed_at']);
            $table->dropConstrainedForeignId('event_id');
        });
    }
};
