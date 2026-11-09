<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Report scheduler, stored generated reports and delivery tracking.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // comprehensive | catering | housekeeping | hospitality | conference | compliance | comparison
            $table->string('report_type', 30)->default('comprehensive');
            // previous_day | previous_week | previous_month | previous_quarter | previous_half | previous_year
            $table->string('period', 30)->default('previous_day');
            // daily | weekly | monthly | quarterly | half_yearly | annually
            $table->string('frequency', 20)->default('daily');
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->unsignedTinyInteger('day_of_month')->nullable();
            $table->string('delivery_time', 5)->default('08:00');
            // null = all active campuses
            $table->json('campus_ids')->nullable();
            $table->boolean('individual_reports')->default(true);
            $table->boolean('consolidated_report')->default(true);
            $table->json('modules')->nullable();
            $table->json('formats');
            // {roles: [...], users: [...], emails: [...]}
            $table->json('recipients');
            $table->string('template', 40)->default('standard');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('next_run_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('generated_reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('batch')->index();
            $table->foreignId('report_schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('report_type', 30);
            $table->date('period_from');
            $table->date('period_to');
            $table->json('campus_ids')->nullable();
            $table->string('scope', 20); // campus | consolidated
            $table->string('format', 10);
            $table->string('path')->nullable();
            // generated | failed
            $table->string('status', 20);
            $table->text('error')->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('report_distribution_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('batch')->index();
            $table->foreignId('report_schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_email');
            // pending | sent | failed
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_distribution_logs');
        Schema::dropIfExists('generated_reports');
        Schema::dropIfExists('report_schedules');
    }
};
