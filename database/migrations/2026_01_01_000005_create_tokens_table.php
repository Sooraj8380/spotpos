<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->string('token_number', 30)->index();
            $table->date('token_date')->index();
            $table->unsignedInteger('sequence_number');
            $table->enum('status', ['active', 'preparing', 'ready', 'completed', 'cancelled'])
                ->default('active')
                ->index();
            $table->timestamp('issued_at')->useCurrent();
            $table->unsignedInteger('printed_count')->default(0);
            $table->timestamp('last_printed_at')->nullable();
            $table->timestamps();

            $table->unique(['token_date', 'sequence_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tokens');
    }
};
