<?php

namespace App\Services\Records;

use App\Enums\OperationalModule;
use App\Models\Campus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Unique, readable record references, e.g. CAT-LK-20261109 for a daily
 * report or CNF-LK-20261109-003 for the third conference that day.
 * Must be called inside a transaction; the campus row is locked so
 * concurrent submissions cannot pick the same sequence number.
 */
class ReferenceGenerator
{
    public function next(OperationalModule $module, Campus $campus, Carbon $date): string
    {
        Campus::query()->whereKey($campus->id)->lockForUpdate()->first();

        $base = sprintf('%s-%s-%s', $module->referencePrefix(), $campus->code, $date->format('Ymd'));

        if ($module->isDailyReport()) {
            return $base;
        }

        $last = DB::table($module->table())->where('reference', 'like', $base.'-%')->max('reference');
        $sequence = $last ? ((int) substr($last, strrpos($last, '-') + 1)) + 1 : 1;

        return sprintf('%s-%03d', $base, $sequence);
    }

    public function forCorrection(): string
    {
        $base = 'COR-'.now()->format('Ymd');
        $last = DB::table('correction_requests')->where('reference', 'like', $base.'-%')->lockForUpdate()->max('reference');
        $sequence = $last ? ((int) substr($last, strrpos($last, '-') + 1)) + 1 : 1;

        return sprintf('%s-%04d', $base, $sequence);
    }
}
