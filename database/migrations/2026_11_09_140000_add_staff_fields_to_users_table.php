<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The users table is the Staff Database: every authenticated user is a
 * registered KSG staff member. Authentication is passwordless (email OTP),
 * so the password column becomes optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('staff_number', 50)->nullable()->unique()->after('id');
            $table->string('phone', 30)->nullable()->after('email');
            $table->string('department')->nullable()->after('phone');
            $table->string('job_title')->nullable()->after('department');
            $table->boolean('is_active')->default(true)->index()->after('job_title');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['staff_number']);
            $table->dropIndex(['is_active']);
            $table->dropColumn([
                'staff_number', 'phone', 'department', 'job_title',
                'is_active', 'last_login_at', 'last_login_ip',
            ]);
        });
    }
};
