<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The charge-sheet basis a conference is priced on: full-day package,
 * half-day package or venue hire (see App\Enums\ConferencePackage).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conference_records', function (Blueprint $table) {
            $table->string('conference_package', 20)->default('full_day')->after('category_id');
        });
    }

    public function down(): void
    {
        Schema::table('conference_records', function (Blueprint $table) {
            $table->dropColumn('conference_package');
        });
    }
};
