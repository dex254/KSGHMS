<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;

/**
 * Ownership and workflow columns shared by every operational record, so each
 * record can always answer who created, entered, submitted, modified,
 * reviewed and approved it, and when.
 */
class RecordColumns
{
    public static function add(Blueprint $table): void
    {
        $table->string('status', 30)->default('draft')->index();
        // Staff member responsible for the information (may differ from the person entering it).
        $table->foreignId('responsible_staff_id')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('created_by')->constrained('users');
        $table->foreignId('entered_by')->nullable()->constrained('users');
        $table->timestamp('entered_at')->nullable();
        $table->foreignId('submitted_by')->nullable()->constrained('users');
        $table->timestamp('submitted_at')->nullable();
        $table->boolean('is_late')->default(false);
        $table->foreignId('updated_by')->nullable()->constrained('users');
        $table->foreignId('reviewed_by')->nullable()->constrained('users');
        $table->timestamp('reviewed_at')->nullable();
        $table->foreignId('approved_by')->nullable()->constrained('users');
        $table->timestamp('approved_at')->nullable();
        $table->foreignId('rejected_by')->nullable()->constrained('users');
        $table->timestamp('rejected_at')->nullable();
        $table->text('rejection_reason')->nullable();
        $table->timestamp('locked_at')->nullable();
        $table->timestamp('amended_at')->nullable();
        $table->timestamps();
    }
}
