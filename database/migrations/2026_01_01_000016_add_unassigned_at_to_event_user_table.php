<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_user', function (Blueprint $table): void {
            $table->timestamp('unassigned_at')->nullable()->after('assigned_at');
        });
    }

    public function down(): void
    {
        Schema::table('event_user', function (Blueprint $table): void {
            $table->dropColumn('unassigned_at');
        });
    }
};
