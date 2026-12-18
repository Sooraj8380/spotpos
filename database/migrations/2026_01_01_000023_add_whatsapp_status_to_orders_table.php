<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('whatsapp_status', 20)->nullable()->after('completed_at')->index();
            $table->timestamp('whatsapp_sent_at')->nullable()->after('whatsapp_status');
            $table->string('whatsapp_request_id', 120)->nullable()->after('whatsapp_sent_at');
            $table->text('whatsapp_error')->nullable()->after('whatsapp_request_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['whatsapp_status']);
            $table->dropColumn([
                'whatsapp_status',
                'whatsapp_sent_at',
                'whatsapp_request_id',
                'whatsapp_error',
            ]);
        });
    }
};
