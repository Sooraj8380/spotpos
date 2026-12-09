<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_product', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('stock_status', 20)->default('in_stock');
            $table->timestamps();

            $table->unique(['event_id', 'product_id']);
            $table->index(['event_id', 'stock_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_product');
    }
};
