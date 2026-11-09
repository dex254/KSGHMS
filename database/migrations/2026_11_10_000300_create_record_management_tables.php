<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Correction requests, preserved amendments and the immutable audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('correction_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->morphs('record');
            $table->string('record_reference', 40);
            $table->foreignId('campus_id')->constrained();
            $table->string('module', 30);
            $table->date('reporting_date');
            $table->json('original_values');
            $table->json('proposed_values');
            $table->text('reason');
            $table->text('explanation')->nullable();
            // pending | approved | rejected | applied
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('requested_by')->constrained('users');
            $table->dateTime('requested_at');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_notes')->nullable();
            $table->string('previous_record_status', 30)->nullable();
            $table->timestamps();
        });

        // Every amendment keeps the values before and after, so an original
        // submission can always be reconstructed.
        Schema::create('record_amendments', function (Blueprint $table) {
            $table->id();
            $table->morphs('record');
            $table->foreignId('correction_request_id')->constrained();
            $table->json('original_values');
            $table->json('amended_values');
            $table->foreignId('approved_by')->constrained('users');
            $table->dateTime('approved_at');
            $table->foreignId('amended_by')->constrained('users');
            $table->dateTime('amended_at');
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('staff_name')->nullable();
            $table->string('staff_reference', 60)->nullable();
            $table->string('action', 60)->index();
            $table->string('module', 40)->index();
            $table->nullableMorphs('auditable');
            $table->string('record_reference', 60)->nullable()->index();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('context')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        // Defence in depth: on MySQL/MariaDB the database itself refuses to
        // change or remove audit entries.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared("CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit log entries are immutable.'");
            DB::unprepared("CREATE TRIGGER audit_logs_no_delete BEFORE DELETE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit log entries cannot be deleted.'");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_delete');
        }
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('record_amendments');
        Schema::dropIfExists('correction_requests');
    }
};
