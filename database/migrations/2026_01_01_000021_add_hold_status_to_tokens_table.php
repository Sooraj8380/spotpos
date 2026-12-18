<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->rebuildSqliteTokensTable([
                'active',
                'preparing',
                'ready',
                'hold',
                'completed',
                'cancelled',
            ]);

            return;
        }

        DB::statement("ALTER TABLE tokens MODIFY COLUMN status ENUM('active', 'preparing', 'ready', 'hold', 'completed', 'cancelled') NOT NULL DEFAULT 'active'");
    }

    public function down(): void
    {
        DB::table('tokens')
            ->where('status', 'hold')
            ->update(['status' => 'active']);

        if (DB::getDriverName() === 'sqlite') {
            $this->rebuildSqliteTokensTable([
                'active',
                'preparing',
                'ready',
                'completed',
                'cancelled',
            ]);

            return;
        }

        DB::statement("ALTER TABLE tokens MODIFY COLUMN status ENUM('active', 'preparing', 'ready', 'completed', 'cancelled') NOT NULL DEFAULT 'active'");
    }

    /**
     * SQLite enforces enum values via a table-level CHECK constraint that cannot be altered in place.
     * Indexes are added after dropping the original table because SQLite index names are database-global.
     *
     * @param array<int, string> $allowedStatuses
     */
    private function rebuildSqliteTokensTable(array $allowedStatuses): void
    {
        Schema::disableForeignKeyConstraints();

        Schema::create('tokens_tmp', function (Blueprint $table) use ($allowedStatuses): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();
            $table->string('token_number', 30);
            $table->string('token_scope', 64);
            $table->date('token_date');
            $table->unsignedInteger('sequence_number');
            $table->enum('status', $allowedStatuses)->default('active');
            $table->timestamp('issued_at')->useCurrent();
            $table->unsignedInteger('printed_count')->default(0);
            $table->timestamp('last_printed_at')->nullable();
            $table->timestamps();
        });

        DB::statement('INSERT INTO tokens_tmp (id, order_id, event_id, token_number, token_scope, token_date, sequence_number, status, issued_at, printed_count, last_printed_at, created_at, updated_at) SELECT id, order_id, event_id, token_number, token_scope, token_date, sequence_number, status, issued_at, printed_count, last_printed_at, created_at, updated_at FROM tokens');

        Schema::drop('tokens');
        Schema::rename('tokens_tmp', 'tokens');

        Schema::table('tokens', function (Blueprint $table): void {
            $table->unique('order_id');
            $table->index('token_number');
            $table->index('token_scope');
            $table->index('token_date');
            $table->index('status');
            $table->unique(['token_scope', 'sequence_number'], 'tokens_scope_sequence_unique');
        });

        Schema::enableForeignKeyConstraints();
    }
};
