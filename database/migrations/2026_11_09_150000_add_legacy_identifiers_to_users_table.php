<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identifiers carried over from the KSG staff register (ksgpas.staff) so
 * imported staff can be matched on re-import.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('external_id')->nullable()->unique()->after('id');
            $table->string('id_number', 50)->nullable()->after('staff_number');
            $table->string('employee_id', 50)->nullable()->after('id_number');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['external_id']);
            $table->dropColumn(['external_id', 'id_number', 'employee_id']);
        });
    }
};
