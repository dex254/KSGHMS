<?php

namespace App\Services\Reporting;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Turns report / dashboard filter input into a ReportingPeriod.
 *
 * Supported "period" values: today, yesterday, this_week, this_month,
 * daily (date), weekly (week = 2026-W45), monthly (month = 2026-11),
 * quarterly (year + quarter 1–4, or quarter_start = 2026-02 for a custom
 * three months), half_yearly (year + half 1–2, or half_start = 2026-03),
 * annual (year), custom (from + to).
 */
class PeriodResolver
{
    public const OPTIONS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'this_week' => 'This week',
        'this_month' => 'This month',
        'daily' => 'Daily (select date)',
        'weekly' => 'Weekly',
        'monthly' => 'Monthly',
        'quarterly' => 'Quarterly (3 months)',
        'half_yearly' => 'Half-yearly (6 months)',
        'annual' => 'Annual',
        'custom' => 'Custom date range',
    ];

    /** @param  array<string, mixed>  $input */
    public function resolve(array $input, string $default = 'this_month'): ReportingPeriod
    {
        $period = $input['period'] ?? $default;
        $today = today();

        try {
            return match ($period) {
                'today' => ReportingPeriod::between($today, $today, 'daily', 'Today, '.$today->format('j M Y')),
                'yesterday' => $this->day($today->copy()->subDay(), 'Yesterday, '),
                'this_week' => ReportingPeriod::between($today->copy()->startOfWeek(), $today->copy()->endOfWeek(), 'weekly', 'This week ('.$today->copy()->startOfWeek()->format('j M').' – '.$today->copy()->endOfWeek()->format('j M Y').')'),
                'this_month' => ReportingPeriod::between($today->copy()->startOfMonth(), $today->copy()->endOfMonth(), 'monthly', $today->format('F Y')),
                'daily' => $this->day(Carbon::parse($input['date'] ?? $today)),
                'weekly' => $this->week((string) ($input['week'] ?? $today->format('o-\WW'))),
                'monthly' => $this->month((string) ($input['month'] ?? $today->format('Y-m'))),
                'quarterly' => $this->quarter($input),
                'half_yearly' => $this->half($input),
                'annual' => $this->year((int) ($input['year'] ?? $today->year)),
                'custom' => $this->custom($input),
                default => throw new \InvalidArgumentException('Unknown period'),
            };
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            throw ValidationException::withMessages(['period' => 'Please choose a valid reporting period.']);
        }
    }

    /** Relative periods used by the report scheduler. */
    public function relative(string $period, ?Carbon $now = null): ReportingPeriod
    {
        $today = ($now ?? now())->copy()->startOfDay();

        return match ($period) {
            'previous_day' => $this->day($today->copy()->subDay()),
            'previous_week' => $this->week($today->copy()->subWeek()->format('o-\WW')),
            'previous_month' => $this->month($today->copy()->subMonthNoOverflow()->format('Y-m')),
            'previous_quarter' => $this->quarter(['year' => $today->copy()->subMonthsNoOverflow(3)->year, 'quarter' => $today->copy()->subMonthsNoOverflow(3)->quarter]),
            'previous_half' => $this->half(['year' => $today->copy()->subMonthsNoOverflow(6)->year, 'half' => $today->copy()->subMonthsNoOverflow(6)->month <= 6 ? 1 : 2]),
            'previous_year' => $this->year($today->year - 1),
            default => throw new \InvalidArgumentException("Unknown relative period [{$period}]"),
        };
    }

    private function day(Carbon $date, string $prefix = ''): ReportingPeriod
    {
        return ReportingPeriod::between($date, $date, 'daily', $prefix.$date->format('l j F Y'));
    }

    private function week(string $week): ReportingPeriod
    {
        if (! preg_match('/^(\d{4})-W(\d{1,2})$/', $week, $m)) {
            throw new \InvalidArgumentException('Invalid week');
        }
        $start = Carbon::now()->setISODate((int) $m[1], (int) $m[2])->startOfWeek(Carbon::MONDAY);
        $end = $start->copy()->addDays(6);

        return ReportingPeriod::between($start, $end, 'weekly', 'Week '.(int) $m[2].', '.$m[1].' ('.$start->format('j M').' – '.$end->format('j M Y').')');
    }

    private function month(string $month): ReportingPeriod
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();

        return ReportingPeriod::between($start, $start->copy()->endOfMonth(), 'monthly', $start->format('F Y'));
    }

    private function quarter(array $input): ReportingPeriod
    {
        if (! empty($input['quarter_start'])) {
            $start = Carbon::createFromFormat('!Y-m', (string) $input['quarter_start'])->startOfMonth();
            $end = $start->copy()->addMonthsNoOverflow(2)->endOfMonth();

            return ReportingPeriod::between($start, $end, 'quarterly', $start->format('M Y').' – '.$end->format('M Y'));
        }

        $year = (int) ($input['year'] ?? today()->year);
        $quarter = max(1, min(4, (int) ($input['quarter'] ?? today()->quarter)));
        $start = Carbon::create($year, ($quarter - 1) * 3 + 1, 1);
        $end = $start->copy()->addMonthsNoOverflow(2)->endOfMonth();

        return ReportingPeriod::between($start, $end, 'quarterly', 'Q'.$quarter.' '.$year.' ('.$start->format('M').' – '.$end->format('M').')');
    }

    private function half(array $input): ReportingPeriod
    {
        if (! empty($input['half_start'])) {
            $start = Carbon::createFromFormat('!Y-m', (string) $input['half_start'])->startOfMonth();
            $end = $start->copy()->addMonthsNoOverflow(5)->endOfMonth();

            return ReportingPeriod::between($start, $end, 'half_yearly', $start->format('M Y').' – '.$end->format('M Y'));
        }

        $year = (int) ($input['year'] ?? today()->year);
        $half = (int) ($input['half'] ?? (today()->month <= 6 ? 1 : 2)) === 2 ? 2 : 1;
        $start = Carbon::create($year, $half === 1 ? 1 : 7, 1);
        $end = $start->copy()->addMonthsNoOverflow(5)->endOfMonth();

        return ReportingPeriod::between($start, $end, 'half_yearly', ($half === 1 ? 'January – June ' : 'July – December ').$year);
    }

    private function year(int $year): ReportingPeriod
    {
        if ($year < 2000 || $year > 2100) {
            throw new \InvalidArgumentException('Invalid year');
        }

        return ReportingPeriod::between(Carbon::create($year, 1, 1), Carbon::create($year, 12, 31), 'annual', 'January – December '.$year);
    }

    private function custom(array $input): ReportingPeriod
    {
        if (empty($input['from']) || empty($input['to'])) {
            throw ValidationException::withMessages(['from' => 'Select both a From date and a To date.']);
        }
        $from = Carbon::parse($input['from']);
        $to = Carbon::parse($input['to']);
        if ($to->lt($from)) {
            throw ValidationException::withMessages(['to' => 'The To date must be on or after the From date.']);
        }
        if ($from->diffInDays($to) > 3660) {
            throw ValidationException::withMessages(['to' => 'Custom ranges are limited to ten years.']);
        }

        return ReportingPeriod::between($from, $to);
    }
}
