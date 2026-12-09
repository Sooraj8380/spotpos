<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tokens', function (Blueprint $table) {
            $table->foreignId('event_id')
                ->nullable()
                ->after('order_id')
                ->constrained('events')
                ->nullOnDelete();

            $table->string('token_scope', 64)
                ->nullable()
                ->after('token_number')
                ->index();
        });

        DB::table('tokens')
            ->select(['id', 'event_id', 'token_date'])
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $scope = $row->event_id
                        ? 'event:' . $row->event_id
                        : 'date:' . substr((string) $row->token_date, 0, 10);

                    DB::table('tokens')
                        ->where('id', $row->id)
                        ->update(['token_scope' => $scope]);
                }
            });

        Schema::table('tokens', function (Blueprint $table) {
            if (DB::getDriverName() !== 'sqlite') {
                $table->string('token_scope', 64)->nullable(false)->change();
            }
            $table->dropUnique(['token_date', 'sequence_number']);
            $table->unique(['token_scope', 'sequence_number'], 'tokens_scope_sequence_unique');
        });
    }

    public function down(): void
    {
        Schema::table('tokens', function (Blueprint $table) {
            $table->dropUnique('tokens_scope_sequence_unique');
            $table->unique(['token_date', 'sequence_number']);
            $table->dropColumn('token_scope');
            $table->dropConstrainedForeignId('event_id');
        });
    }
};
