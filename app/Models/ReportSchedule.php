<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'report_type', 'period', 'frequency', 'day_of_week', 'day_of_month', 'delivery_time',
    'campus_ids', 'individual_reports', 'consolidated_report', 'modules', 'formats', 'recipients',
    'template', 'is_active',
])]
class ReportSchedule extends Model
{
    public const FREQUENCIES = [
        'daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly',
        'quarterly' => 'Quarterly', 'half_yearly' => 'Half-yearly', 'annually' => 'Annually',
    ];

    public const PERIODS = [
        'previous_day' => 'Previous day', 'previous_week' => 'Previous week', 'previous_month' => 'Previous month',
        'previous_quarter' => 'Previous quarter', 'previous_half' => 'Previous half-year', 'previous_year' => 'Previous year',
    ];

    protected function casts(): array
    {
        return [
            'campus_ids' => 'array',
            'modules' => 'array',
            'formats' => 'array',
            'recipients' => 'array',
            'individual_reports' => 'boolean',
            'consolidated_report' => 'boolean',
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
            'next_run_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function generatedReports(): HasMany
    {
        return $this->hasMany(GeneratedReport::class)->latest();
    }

    public function distributionLogs(): HasMany
    {
        return $this->hasMany(ReportDistributionLog::class)->latest();
    }
}
