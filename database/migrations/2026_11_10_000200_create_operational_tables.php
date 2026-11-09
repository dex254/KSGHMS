<?php

use App\Support\RecordColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catering, housekeeping, hospitality and conference records, plus the
 * administrator-configurable categories each module uses.
 */
return new class extends Migration
{
    public function up(): void
    {
        // One table holds the configurable categories of every module
        // (catering participant categories, room categories, hospitality
        // service categories and conference categories).
        Schema::create('operational_categories', function (Blueprint $table) {
            $table->id();
            $table->string('module', 30)->index();
            $table->string('name');
            $table->string('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['module', 'name']);
        });

        Schema::create('catering_daily_records', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('campus_id')->constrained();
            $table->date('reporting_date');
            $table->string('department')->nullable();
            $table->unsignedInteger('paid_staff')->default(0);
            $table->unsignedInteger('unpaid_staff')->default(0);
            $table->unsignedInteger('total_staff')->default(0);
            $table->unsignedInteger('other_participants')->default(0);
            $table->unsignedInteger('total_participants')->default(0);
            $table->text('notes')->nullable();
            RecordColumns::add($table);
            // One daily catering report per campus per date.
            $table->unique(['campus_id', 'reporting_date']);
        });

        Schema::create('catering_participant_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catering_daily_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('operational_categories');
            $table->unsignedInteger('participants')->default(0);
            $table->timestamps();
            $table->unique(['catering_daily_record_id', 'category_id'], 'catering_counts_unique');
        });

        Schema::create('housekeeping_daily_records', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('campus_id')->constrained();
            $table->date('reporting_date');
            $table->foreignId('housekeeper_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('total_rooms')->default(0);
            $table->unsignedInteger('rooms_out_of_service')->default(0);
            $table->unsignedInteger('available_rooms')->default(0);
            $table->unsignedInteger('rooms_occupied')->default(0);
            $table->unsignedInteger('rooms_slept_in')->default(0);
            $table->unsignedInteger('vacant_rooms')->default(0);
            $table->decimal('occupancy_rate', 5, 2)->default(0);
            $table->text('maintenance_issues')->nullable();
            $table->text('incidents')->nullable();
            $table->text('operational_notes')->nullable();
            $table->text('comments')->nullable();
            RecordColumns::add($table);
            $table->unique(['campus_id', 'reporting_date']);
        });

        Schema::create('housekeeping_room_figures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('housekeeping_daily_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('operational_categories');
            $table->unsignedInteger('total_rooms')->default(0);
            $table->unsignedInteger('rooms_out_of_service')->default(0);
            $table->unsignedInteger('rooms_occupied')->default(0);
            $table->unsignedInteger('rooms_slept_in')->default(0);
            $table->timestamps();
            $table->unique(['housekeeping_daily_record_id', 'category_id'], 'housekeeping_figures_unique');
        });

        Schema::create('hospitality_records', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('campus_id')->constrained();
            $table->date('reporting_date');
            $table->foreignId('category_id')->nullable()->constrained('operational_categories');
            $table->string('service_type')->nullable();
            $table->text('service_description')->nullable();
            $table->unsignedInteger('guests_served')->default(0);
            $table->unsignedInteger('ksg_staff_served')->default(0);
            $table->unsignedInteger('external_guests_served')->default(0);
            $table->unsignedInteger('total_beneficiaries')->default(0);
            $table->string('event_nature')->nullable();
            $table->text('resources_required')->nullable();
            $table->text('resources_utilised')->nullable();
            $table->decimal('additional_costs', 12, 2)->nullable();
            $table->decimal('duration_hours', 6, 2)->nullable();
            $table->text('notes')->nullable();
            RecordColumns::add($table);
            $table->index(['campus_id', 'reporting_date']);
        });

        Schema::create('conference_records', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('campus_id')->constrained();
            $table->date('reporting_date');
            $table->string('name');
            $table->string('organiser')->nullable();
            $table->string('organising_department')->nullable();
            $table->foreignId('category_id')->nullable()->constrained('operational_categories');
            $table->text('description')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('venue')->nullable();
            $table->string('room')->nullable();
            $table->unsignedInteger('number_of_days')->default(0);
            $table->unsignedInteger('ksg_participants')->default(0);
            $table->unsignedInteger('external_participants')->default(0);
            $table->unsignedInteger('total_participants')->default(0);
            $table->boolean('accommodation_required')->default(false);
            $table->unsignedInteger('rooms_required')->default(0);
            $table->unsignedInteger('rooms_allocated')->default(0);
            $table->text('facilities_required')->nullable();
            $table->text('additional_requirements')->nullable();
            $table->boolean('catering_required')->default(false);
            $table->unsignedInteger('breakfast_count')->default(0);
            $table->unsignedInteger('lunch_count')->default(0);
            $table->unsignedInteger('dinner_count')->default(0);
            $table->unsignedInteger('refreshments_count')->default(0);
            $table->text('special_catering')->nullable();
            // planned | confirmed | ongoing | completed | cancelled
            $table->string('conference_status', 20)->default('planned');
            $table->text('comments')->nullable();
            RecordColumns::add($table);
            // Several conferences may share a campus and date: index only, no unique.
            $table->index(['campus_id', 'reporting_date']);
            $table->index(['start_date', 'end_date']);
        });

        Schema::create('record_attachments', function (Blueprint $table) {
            $table->id();
            $table->morphs('record');
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('record_attachments');
        Schema::dropIfExists('conference_records');
        Schema::dropIfExists('hospitality_records');
        Schema::dropIfExists('housekeeping_room_figures');
        Schema::dropIfExists('housekeeping_daily_records');
        Schema::dropIfExists('catering_participant_counts');
        Schema::dropIfExists('catering_daily_records');
        Schema::dropIfExists('operational_categories');
    }
};
