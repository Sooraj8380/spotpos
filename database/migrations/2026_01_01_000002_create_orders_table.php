<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->string('token_number', 30)->nullable()->index();
            $table->string('customer_name', 120);
            $table->string('customer_mobile', 25)->index();
            $table->unsignedInteger('total_products')->default(0);
            $table->decimal('subtotal', 12, 2)->default(0.00);
            $table->decimal('gst_amount', 12, 2)->default(0.00);
            $table->decimal('discount_amount', 12, 2)->default(0.00);
            $table->decimal('total_amount', 12, 2)->default(0.00);
            $table->enum('payment_status', ['pending', 'success', 'failed', 'refunded'])
                ->default('pending')
                ->index();
            $table->enum('order_status', [
                'payment_pending',
                'paid',
                'order_received',
                'preparing',
                'ready_for_collection',
                'completed',
                'cancelled',
                'refunded',
            ])->default('payment_pending')->index();
            $table->text('notes')->nullable();
            $table->string('source', 30)->default('qr_menu');
            $table->timestamp('ordered_at')->useCurrent()->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
