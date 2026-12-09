<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('notifications');

        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('group', 'msg91')->delete();
        }
    }

    public function down(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnDelete();
            $table->foreignId('token_id')->nullable()->constrained('tokens')->nullOnDelete();
            $table->string('channel', 30)->default('whatsapp');
            $table->string('provider', 30)->default('msg91');
            $table->enum('event_type', [
                'order_confirmation',
                'payment_success',
                'token_issued',
                'order_ready',
                'custom',
            ])->index();
            $table->string('recipient_mobile', 25)->index();
            $table->string('template_id', 100)->nullable();
            $table->json('message_payload')->nullable();
            $table->enum('status', ['pending', 'sent', 'delivered', 'failed'])
                ->default('pending')
                ->index();
            $table->string('provider_message_id', 120)->nullable();
            $table->json('provider_response')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }
};
