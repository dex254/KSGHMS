<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Charge-sheet pricing of rooms and meals: hostels belong to room
 * categories, each hostel package line is a room category and board basis
 * priced from the campus price list, and catering records the meals served
 * to each group.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The room categories a hostel offers, e.g. Mombasa's Ultra-Modern Complex has four.
        Schema::create('hostel_room_categories', function (Blueprint $table) {
            $table->foreignId('hostel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('operational_categories');
            $table->primary(['hostel_id', 'category_id']);
        });

        Schema::table('housekeeping_hostel_lines', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('hostel_id')->constrained('operational_categories');
            // bed_only | bed_breakfast | half_board | full_board
            $table->string('board_basis', 20)->nullable()->after('category_id');
        });

        Schema::create('catering_meal_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catering_daily_record_id')->constrained()->cascadeOnDelete();
            // breakfast_standard | breakfast_executive | tea_standard | tea_executive | lunch | dinner
            $table->string('meal', 30);
            $table->unsignedInteger('paid_staff')->default(0);
            $table->unsignedInteger('unpaid_staff')->default(0);
            $table->unsignedInteger('other_participants')->default(0);
            $table->timestamps();
            $table->unique(['catering_daily_record_id', 'meal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_meal_counts');
        Schema::table('housekeeping_hostel_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn('board_basis');
        });
        Schema::dropIfExists('hostel_room_categories');
    }
};
