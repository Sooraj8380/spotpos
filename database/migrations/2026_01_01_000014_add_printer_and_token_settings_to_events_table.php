<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->string('token_prefix', 12)->nullable()->after('code');
            $table->string('printer_mode', 30)->default('stall_browser')->after('is_active');
            $table->string('printer_name', 100)->nullable()->after('printer_mode');
            $table->string('printer_ip', 45)->nullable()->after('printer_name');
            $table->unsignedSmallInteger('printer_port')->default(9100)->after('printer_ip');
            $table->unsignedTinyInteger('printer_paper_width')->default(80)->after('printer_port');
            $table->boolean('printer_auto_print')->default(true)->after('printer_paper_width');
            $table->timestamp('ended_at')->nullable()->after('printer_auto_print');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn([
                'token_prefix',
                'printer_mode',
                'printer_name',
                'printer_ip',
                'printer_port',
                'printer_paper_width',
                'printer_auto_print',
                'ended_at',
            ]);
        });
    }
};
