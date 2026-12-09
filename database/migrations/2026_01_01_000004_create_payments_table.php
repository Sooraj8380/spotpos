<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('razorpay_order_id', 100)->nullable()->unique();
            $table->string('razorpay_payment_id', 100)->nullable()->unique();
            $table->string('razorpay_signature', 255)->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 10)->default('INR');
            $table->string('payment_method', 50)->nullable();
            $table->enum('status', ['pending', 'success', 'failed', 'refunded'])
                ->default('pending')
                ->index();
            $table->decimal('refunded_amount', 12, 2)->default(0.00);
            $table->string('refund_id', 100)->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->json('verification_payload')->nullable();
            $table->json('webhook_payload')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->timestamp('payment_date')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
