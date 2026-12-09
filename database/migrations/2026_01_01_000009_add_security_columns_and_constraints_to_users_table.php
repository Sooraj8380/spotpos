<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('password_changed_at')->nullable()->after('password');
            $table->unsignedSmallInteger('failed_login_attempts')->default(0)->after('last_login_at');
            $table->timestamp('locked_until')->nullable()->after('failed_login_attempts');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE users ADD CONSTRAINT chk_users_name_length CHECK (CHAR_LENGTH(TRIM(name)) >= 2)');
            DB::statement("ALTER TABLE users ADD CONSTRAINT chk_users_email_format CHECK (CHAR_LENGTH(TRIM(email)) >= 5 AND email LIKE '%_@_%._%')");
            DB::statement('ALTER TABLE users ADD CONSTRAINT chk_users_password_hashed CHECK (CHAR_LENGTH(password) >= 60)');
            DB::statement('ALTER TABLE users ADD CONSTRAINT chk_users_phone_length CHECK (phone IS NULL OR (CHAR_LENGTH(TRIM(phone)) >= 7 AND CHAR_LENGTH(TRIM(phone)) <= 25))');
            DB::statement('ALTER TABLE users ADD CONSTRAINT chk_users_failed_attempts CHECK (failed_login_attempts >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            $constraints = [
                'chk_users_name_length',
                'chk_users_email_format',
                'chk_users_password_hashed',
                'chk_users_phone_length',
                'chk_users_failed_attempts',
            ];

            foreach ($constraints as $constraint) {
                try {
                    DB::statement("ALTER TABLE users DROP CONSTRAINT {$constraint}");
                } catch (Throwable) {
                    try {
                        DB::statement("ALTER TABLE users DROP CHECK {$constraint}");
                    } catch (Throwable) {
                        // Ignore if constraint does not exist.
                    }
                }
            }
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'password_changed_at',
                'failed_login_attempts',
                'locked_until',
            ]);
        });
    }
};
