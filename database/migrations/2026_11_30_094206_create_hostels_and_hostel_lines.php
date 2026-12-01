<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Campus hostels and the daily housekeeping figures entered per hostel:
 * rooms occupied by participants and by staff, each at the rate charged
 * that day. The record's room totals are the sums over its hostel lines.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Named by a housekeeper the first time it is reported; only administrators rename it afterwards.
        Schema::create('hostels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->constrained();
            $table->string('name', 120);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['campus_id', 'name']);
        });

        // One package line: a number of rooms at one rate, split into participant and staff rooms.
        Schema::create('housekeeping_hostel_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('housekeeping_daily_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hostel_id')->constrained();
            $table->unsignedInteger('participant_rooms')->default(0);
            $table->decimal('participant_rate', 12, 2)->nullable();
            $table->unsignedInteger('staff_rooms')->default(0);
            $table->decimal('staff_rate', 12, 2)->nullable();
            $table->timestamps();
        });

        Schema::table('housekeeping_daily_records', function (Blueprint $table) {
            $table->unsignedInteger('participant_rooms')->default(0)->after('rooms_occupied');
            $table->unsignedInteger('staff_rooms')->default(0)->after('participant_rooms');
        });

        // Earlier reports did not split occupancy; count their occupied rooms as participant rooms.
        DB::table('housekeeping_daily_records')->update(['participant_rooms' => DB::raw('rooms_occupied')]);
    }

    public function down(): void
    {
        Schema::table('housekeeping_daily_records', function (Blueprint $table) {
            $table->dropColumn(['participant_rooms', 'staff_rooms']);
        });
        Schema::dropIfExists('housekeeping_hostel_lines');
        Schema::dropIfExists('hostels');
    }
};
