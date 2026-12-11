<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->string('print_agent_key', 80)->nullable()->unique()->after('printer_auto_print');
        });

        $existingIds = DB::table('events')
            ->whereNull('print_agent_key')
            ->orWhere('print_agent_key', '')
            ->pluck('id');

        foreach ($existingIds as $eventId) {
            do {
                $key = Str::random(40);
            } while (DB::table('events')->where('print_agent_key', $key)->exists());

            DB::table('events')->where('id', $eventId)->update(['print_agent_key' => $key]);
        }
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropUnique(['print_agent_key']);
            $table->dropColumn('print_agent_key');
        });
    }
};
