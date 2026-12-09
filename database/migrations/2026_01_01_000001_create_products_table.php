<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 180)->index();
            $table->string('slug', 200)->unique();
            $table->string('image', 255)->nullable();
            $table->decimal('price', 10, 2);
            $table->decimal('gst_percentage', 5, 2)->default(0.00);
            $table->decimal('discount_percentage', 5, 2)->default(0.00);
            $table->text('description')->nullable();
            // Strictly two stock status options only: in_stock or out_of_stock.
            $table->enum('stock_status', ['in_stock', 'out_of_stock'])->default('in_stock')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
