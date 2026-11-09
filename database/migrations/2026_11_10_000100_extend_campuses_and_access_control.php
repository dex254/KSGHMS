<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campus registration details, per-campus reporting requirements,
 * individual permission grants and configurable system settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campuses', function (Blueprint $table) {
            $table->string('location')->nullable()->after('name');
            $table->text('description')->nullable()->after('location');
            $table->foreignId('administrator_id')->nullable()->after('description')->constrained('users')->nullOnDelete();
            $table->foreignId('housekeeper_id')->nullable()->after('administrator_id')->constrained('users')->nullOnDelete();
            $table->string('contact_email')->nullable()->after('housekeeper_id');
            $table->string('contact_phone', 30)->nullable()->after('contact_email');
            $table->timestamp('deactivated_at')->nullable()->after('is_active');
            $table->foreignId('created_by')->nullable()->after('deactivated_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('campus_reporting_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->string('module', 30);
            $table->boolean('is_required')->default(false);
            // daily | weekdays
            $table->string('frequency', 20)->default('daily');
            $table->date('effective_from');
            $table->timestamps();
            $table->unique(['campus_id', 'module']);
        });

        Schema::create('permission_user', function (Blueprint $table) {
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['permission_id', 'user_id']);
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->string('group', 60)->nullable()->after('name');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->json('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::table('permissions', fn (Blueprint $table) => $table->dropColumn('group'));
        Schema::dropIfExists('permission_user');
        Schema::dropIfExists('campus_reporting_requirements');
        Schema::table('campuses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('administrator_id');
            $table->dropConstrainedForeignId('housekeeper_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['location', 'description', 'contact_email', 'contact_phone', 'deactivated_at']);
        });
    }
};
