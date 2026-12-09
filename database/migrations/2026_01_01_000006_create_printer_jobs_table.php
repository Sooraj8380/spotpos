<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printer_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('token_id')->nullable()->constrained('tokens')->nullOnDelete();
            $table->enum('job_type', ['token_receipt', 'order_receipt', 'reprint_token', 'reprint_order']);
            $table->string('printer_name', 100)->nullable();
            $table->string('printer_connection', 50)->nullable();
            $table->enum('status', ['pending', 'printing', 'success', 'failed'])
                ->default('pending')
                ->index();
            $table->longText('payload')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('attempts')->default(1);
            $table->foreignId('printed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('printed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printer_jobs');
    }
};
