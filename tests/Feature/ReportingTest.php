<?php

namespace Tests\Feature;

use App\Enums\OperationalModule;
use App\Models\CateringDailyRecord;
use App\Models\ConferenceRecord;
use App\Models\HospitalityRecord;
use App\Models\HousekeepingDailyRecord;
use App\Models\OperationalCategory;
use App\Services\Reporting\ComplianceEngine;
use App\Services\Reporting\PeriodResolver;
use App\Services\Reporting\ReportingPeriod;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReportingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-09 12:00'));
    }

    public function test_reporting_periods_resolve_to_the_right_dates(): void
    {
        $resolver = app(PeriodResolver::class);
        $range = fn (array $input) => [$resolver->resolve($input)->from->toDateString(), $resolver->resolve($input)->to->toDateString()];

        $this->assertSame(['2026-11-05', '2026-11-05'], $range(['period' => 'daily', 'date' => '2026-11-05']));
        $this->assertSame(['2026-11-02', '2026-11-08'], $range(['period' => 'weekly', 'week' => '2026-W45']));
        $this->assertSame(['2026-02-01', '2026-02-28'], $range(['period' => 'monthly', 'month' => '2026-02']));
        $this->assertSame(['2026-04-01', '2026-06-30'], $range(['period' => 'quarterly', 'year' => 2026, 'quarter' => 2]));
        $this->assertSame(['2026-02-01', '2026-04-30'], $range(['period' => 'quarterly', 'quarter_start' => '2026-02']));
        $this->assertSame(['2026-07-01', '2026-12-31'], $range(['period' => 'half_yearly', 'year' => 2026, 'half' => 2]));
        $this->assertSame(['2026-03-01', '2026-08-31'], $range(['period' => 'half_yearly', 'half_start' => '2026-03']));
        $this->assertSame(['2025-01-01', '2025-12-31'], $range(['period' => 'annual', 'year' => 2025]));
        $this->assertSame(['2026-10-01', '2026-10-15'], $range(['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-15']));
        $this->assertSame('month', $resolver->resolve(['period' => 'annual', 'year' => 2025])->granularity());
        $this->assertSame('day', $resolver->resolve(['period' => 'weekly', 'week' => '2026-W45'])->granularity());

        $this->assertSame(['2026-11-08', '2026-11-08'], [$resolver->relative('previous_day')->from->toDateString(), $resolver->relative('previous_day')->to->toDateString()]);
        $this->assertSame('2026-10-01', $resolver->relative('previous_month')->from->toDateString());
        $this->assertSame('2026-07-01', $resolver->relative('previous_quarter')->from->toDateString());
    }

    public function test_periods_step_to_the_previous_and_next_period_of_the_same_kind(): void
    {
        $resolver = app(PeriodResolver::class);
        $step = function (array $input, int $steps) use ($resolver) {
            $period = $resolver->shift($resolver->resolve($input), $steps);

            return [$period->from->toDateString(), $period->to->toDateString(), $period->label];
        };

        $this->assertSame(['2026-11-04', '2026-11-04', 'Wednesday 4 November 2026'], $step(['period' => 'daily', 'date' => '2026-11-05'], -1));
        $this->assertSame(['2026-10-26', '2026-11-01'], array_slice($step(['period' => 'weekly', 'week' => '2026-W45'], -1), 0, 2));
        $this->assertSame(['2026-01-01', '2026-01-31', 'January 2026'], $step(['period' => 'monthly', 'month' => '2025-12'], 1));
        $this->assertSame(['2025-10-01', '2025-12-31', 'Q4 2025 (Oct – Dec)'], $step(['period' => 'quarterly', 'year' => 2026, 'quarter' => 1], -1));
        $this->assertSame(['2025-11-01', '2026-01-31'], array_slice($step(['period' => 'quarterly', 'quarter_start' => '2026-02'], -1), 0, 2));
        $this->assertSame(['2027-01-01', '2027-06-30', 'January – June 2027'], $step(['period' => 'half_yearly', 'year' => 2026, 'half' => 2], 1));
        $this->assertSame(['2024-01-01', '2024-12-31'], array_slice($step(['period' => 'annual', 'year' => 2025], -1), 0, 2));
        $this->assertSame(['2026-09-16', '2026-09-30'], array_slice($step(['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-15'], -1), 0, 2));

        $quarter = $resolver->resolve(['period' => 'quarterly', 'year' => 2026, 'quarter' => 2]);
        $this->assertSame(['period' => 'quarterly', 'year' => 2026, 'quarter' => 2], $resolver->query($quarter));
        $this->assertSame('2026-07-01', $resolver->resolve(['period' => 'previous_quarter', 'month' => '2026-01'])->from->toDateString());
        $this->assertSame(['2026-01-01', '2026-06-30'], [$resolver->resolve(['period' => 'previous_half'])->from->toDateString(), $resolver->resolve(['period' => 'previous_half'])->to->toDateString()]);
    }

    public function test_reports_compare_with_the_previous_period_and_link_to_neighbouring_periods(): void
    {
        $head = $this->staffMember('head-of-housekeeping');
        CateringDailyRecord::factory()->create(['campus_id' => $this->campus('LK')->id, 'reporting_date' => '2026-10-20', 'total_participants' => 50]);
        CateringDailyRecord::factory()->create(['campus_id' => $this->campus('LK')->id, 'reporting_date' => '2026-11-03', 'total_participants' => 75]);

        $query = ['type' => 'catering', 'period' => 'monthly', 'month' => '2026-11', 'breakdown' => 'week'];
        $this->actingAs($head)->get(route('reports.show', $query))->assertOk()
            ->assertSee('Change compared with October 2026.')
            ->assertSee('▲ 50.0%')
            ->assertViewHas('report', fn (array $r) => collect($r['summary'])->firstWhere(0, 'Total participants fed') === ['Total participants fed', 75, 50, '+50.0%'])
            ->assertViewHas('navigation', fn (array $n) => $n['previous']['label'] === 'October 2026'
                && $n['previous']['url'] === route('reports.show', ['type' => 'catering', 'breakdown' => 'week', 'period' => 'monthly', 'month' => '2026-10'])
                && $n['next'] === null);

        $this->actingAs($head)->get(route('reports.show', ['type' => 'catering', 'period' => 'monthly', 'month' => '2026-10']))->assertOk()
            ->assertViewHas('navigation', fn (array $n) => $n['next']['label'] === 'November 2026');

        $csv = $this->actingAs($head)->get(route('reports.export', ['format' => 'csv', 'type' => 'financial', 'period' => 'previous_month']))->assertOk()->getContent();
        $this->assertStringContainsString('Indicator', $csv);

        $summary = $this->actingAs($head)->get(route('reports.export', ['format' => 'xlsx'] + $query))->assertOk();
        $sheet = IOFactory::load($this->tempFile($summary->getContent(), 'xlsx'))->getSheetByName('Executive Summary');
        $this->assertContains('October 2026', $sheet->toArray()[array_search('Indicator', array_column($sheet->toArray(), 0), true)]);
    }

    public function test_financial_summary_can_show_quarter_columns(): void
    {
        $head = $this->staffMember('head-of-housekeeping');
        $lk = ['campus_id' => $this->campus('LK')->id, 'pricing_snapshot' => ['configuration' => [], 'terms' => [], 'lines' => []]];
        HousekeepingDailyRecord::factory()->create($lk + ['reporting_date' => '2026-02-10', 'rooms_occupied' => 4, 'projected_revenue' => 8000]);
        HousekeepingDailyRecord::factory()->create($lk + ['reporting_date' => '2026-11-03', 'rooms_occupied' => 6, 'projected_revenue' => 12000]);

        $this->actingAs($head)->get(route('reports.show', ['type' => 'financial', 'period' => 'annual', 'year' => 2026, 'breakdown' => 'quarter']))->assertOk()
            ->assertSeeInOrder(['Q1 2026 (Jan – Mar)', 'Q2 2026 (Apr – Jun)', 'Q3 2026 (Jul – Sep)', 'Q4 2026 (Oct – Dec)', 'TOTAL'])
            ->assertViewHas('report', fn (array $r) => $r['financial']['unit'] === 'quarter'
                && $r['financial']['rows']['revenue_accommodation']['values']['2026-Q1'] === 8000.0
                && $r['financial']['rows']['revenue_accommodation']['values']['2026-Q4'] === 12000.0
                && $r['financial']['rows']['bed_nights']['total'] === 10);
    }

    public function test_compliance_counts_actual_required_submissions(): void
    {
        $lk = $this->campus('LK');
        $msa = $this->campus('MSA');
        foreach ([$lk, $msa] as $campus) {
            $campus->reportingRequirements()->update(['effective_from' => '2026-11-01']);
        }
        $period = ReportingPeriod::between(Carbon::parse('2026-11-02'), Carbon::parse('2026-11-04'));

        // LK: 3/3 catering on time; MSA: 1 on time, 1 late, 1 missing.
        foreach (['2026-11-02', '2026-11-03', '2026-11-04'] as $day) {
            CateringDailyRecord::factory()->create(['campus_id' => $lk->id, 'reporting_date' => $day]);
        }
        CateringDailyRecord::factory()->create(['campus_id' => $msa->id, 'reporting_date' => '2026-11-02']);
        CateringDailyRecord::factory()->late()->create(['campus_id' => $msa->id, 'reporting_date' => '2026-11-03']);

        $result = app(ComplianceEngine::class)->evaluate($period, collect([$lk->fresh(), $msa->fresh()]), [OperationalModule::Catering]);

        $this->assertSame(100.0, $result['by_campus'][$lk->id]['percentage']);
        $this->assertSame('green', $result['by_campus'][$lk->id]['indicator']);
        $this->assertSame(66.7, $result['by_campus'][$msa->id]['percentage']);
        $this->assertSame(1, $result['by_campus'][$msa->id]['missing']);
        $this->assertSame(1, $result['by_campus'][$msa->id]['late']);
        $this->assertSame('amber', $result['by_campus'][$msa->id]['indicator']);
        // 5 of 6 across both campuses — not the average of daily percentages.
        $this->assertSame(83.3, $result['overall']['percentage']);
        $this->assertSame(6, $result['overall']['required']);
    }

    public function test_optional_and_future_reports_are_never_missing(): void
    {
        $lk = $this->campus('LK');
        $lk->reportingRequirements()->update(['effective_from' => '2026-11-01']);
        $period = ReportingPeriod::between(Carbon::parse('2026-11-08'), Carbon::parse('2026-11-12'));

        $result = app(ComplianceEngine::class)->evaluate($period, collect([$lk->fresh()]));

        // Hospitality and conferences are optional by default.
        $this->assertSame(0, $result['by_campus_module'][$lk->id]['hospitality']['required']);
        // Only 8 Nov has passed its deadline (09 Nov 08:00); 9–12 Nov are not yet due.
        $this->assertSame(2, $result['by_campus'][$lk->id]['required']);
        $this->assertSame('not_yet_due', $result['cells'][$lk->id]['catering']['2026-11-10']->value);
    }

    public function test_reports_and_exports_use_submitted_records(): void
    {
        $head = $this->staffMember('head-of-housekeeping');
        CateringDailyRecord::factory()->create(['campus_id' => $this->campus('LK')->id, 'reporting_date' => '2026-11-03', 'paid_staff' => 30, 'unpaid_staff' => 5, 'total_staff' => 35, 'other_participants' => 15, 'total_participants' => 50]);
        CateringDailyRecord::factory()->create(['campus_id' => $this->campus('EMB')->id, 'reporting_date' => '2026-11-04', 'paid_staff' => 20, 'unpaid_staff' => 0, 'total_staff' => 20, 'other_participants' => 5, 'total_participants' => 25]);
        CateringDailyRecord::factory()->draft()->create(['campus_id' => $this->campus('MSA')->id, 'reporting_date' => '2026-11-04', 'total_participants' => 999]);
        HousekeepingDailyRecord::factory()->create(['campus_id' => $this->campus('LK')->id, 'reporting_date' => '2026-11-03']);

        $query = ['type' => 'comprehensive', 'period' => 'monthly', 'month' => '2026-11'];
        $this->actingAs($head)->get(route('reports.show', $query))->assertOk()
            ->assertSee('Comprehensive operational report')->assertSee('November 2026')->assertSee('Campus comparison')->assertSee('Reporting compliance')
            ->assertViewHas('report', fn ($r) => $r['catering']['totals']['total_participants'] === 75 && $r['catering']['totals']['paid_staff'] === 50);

        $xlsx = $this->actingAs($head)->get(route('reports.export', ['format' => 'xlsx'] + $query))->assertOk();
        $this->assertStringContainsString('spreadsheetml', $xlsx->headers->get('Content-Type'));
        $this->assertStringStartsWith('PK', $xlsx->getContent());

        $book = IOFactory::load($this->tempFile($xlsx->getContent(), 'xlsx'));
        $this->assertSame(['Executive Summary', 'Financial Summary', 'Catering', 'Housekeeping', 'Hospitality', 'Conferences', 'Daily Breakdown', 'Campus Comparison', 'Reporting Compliance'], $book->getSheetNames());

        $pdf = $this->actingAs($head)->get(route('reports.export', ['format' => 'pdf'] + $query))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $csv = $this->actingAs($head)->get(route('reports.export', ['format' => 'csv', 'type' => 'catering', 'period' => 'monthly', 'month' => '2026-11']))->assertOk();
        $this->assertStringContainsString('Lower Kabete Campus', $csv->getContent());
        $this->assertStringNotContainsString('999', $csv->getContent());

        $this->assertDatabaseHas('audit_logs', ['action' => 'report_downloaded', 'user_id' => $head->id]);
    }

    public function test_module_reports_total_projected_amounts_and_count_unpriced_records(): void
    {
        $head = $this->staffMember('head-of-housekeeping');
        $priced = ['pricing_snapshot' => ['configuration' => [], 'terms' => [], 'lines' => []]];
        HousekeepingDailyRecord::factory()->create($priced + ['campus_id' => $this->campus('LK')->id, 'reporting_date' => '2026-11-03', 'projected_revenue' => 24000, 'projected_cost' => 1200.5]);
        HousekeepingDailyRecord::factory()->create($priced + ['campus_id' => $this->campus('MSA')->id, 'reporting_date' => '2026-11-03', 'projected_revenue' => 9000, 'projected_cost' => 600]);
        HousekeepingDailyRecord::factory()->create(['campus_id' => $this->campus('EMB')->id, 'reporting_date' => '2026-11-04']);

        $query = ['type' => 'housekeeping', 'period' => 'monthly', 'month' => '2026-11', 'campus_ids' => [$this->campus('LK')->id, $this->campus('MSA')->id, $this->campus('EMB')->id]];
        $this->actingAs($head)->get(route('reports.show', $query))->assertOk()
            ->assertSee('Accommodation revenue (KES)')
            ->assertSee('33,000.00')
            ->assertSee('1,800.50')
            ->assertSee('1 of 3 record(s) had no active campus prices')
            ->assertViewHas('report', fn ($r) => $r['housekeeping']['by_campus'][$this->campus('LK')->id]['projected_revenue'] === 24000);

        $csv = $this->actingAs($head)->get(route('reports.export', ['format' => 'csv'] + $query))->assertOk()->getContent();
        $this->assertStringContainsString('Revenue (KES)', $csv);
        $this->assertStringContainsString('24000', $csv);
    }

    public function test_financial_summary_adds_volumes_revenues_and_costs_by_week(): void
    {
        $head = $this->staffMember('head-of-housekeeping');
        $lk = ['campus_id' => $this->campus('LK')->id, 'pricing_snapshot' => ['configuration' => [], 'terms' => [], 'lines' => []]];
        $category = fn (string $name) => OperationalCategory::where('module', 'conference')->where('name', $name)->value('id');
        HousekeepingDailyRecord::factory()->create($lk + ['reporting_date' => '2026-11-03', 'rooms_occupied' => 10, 'projected_revenue' => 20000, 'projected_cost' => 1000]);
        HousekeepingDailyRecord::factory()->create($lk + ['reporting_date' => '2026-11-10', 'rooms_occupied' => 5, 'projected_revenue' => 10000, 'projected_cost' => 500]);
        CateringDailyRecord::factory()->create($lk + ['reporting_date' => '2026-11-04', 'total_participants' => 50, 'projected_revenue' => 6500, 'projected_cost' => 4000]);
        HospitalityRecord::factory()->create($lk + ['reporting_date' => '2026-11-04', 'projected_cost' => 1500, 'additional_costs' => 500]);
        ConferenceRecord::factory()->create($lk + ['reporting_date' => '2026-11-05', 'start_date' => '2026-11-05', 'end_date' => '2026-11-05',
            'category_id' => $category('Conference'), 'total_participants' => 40, 'projected_revenue' => 140000, 'projected_cost' => 20000]);
        ConferenceRecord::factory()->create($lk + ['reporting_date' => '2026-11-12', 'start_date' => '2026-11-12', 'end_date' => '2026-11-12',
            'category_id' => $category('Training programme'), 'total_participants' => 25, 'projected_revenue' => 87500]);
        HousekeepingDailyRecord::factory()->create(['campus_id' => $this->campus('LK')->id, 'reporting_date' => '2026-11-11', 'rooms_occupied' => 3]);

        $query = ['type' => 'financial', 'period' => 'monthly', 'month' => '2026-11'];
        $this->actingAs($head)->get(route('reports.show', $query))->assertOk()
            ->assertSeeInOrder(['Financial summary', 'Week 1 (1 Nov)', 'Week 2 (2 Nov – 8 Nov)', 'Week 6 (30 Nov)', 'TOTAL'])
            ->assertSee('1 record(s) in this period had no active campus prices')
            ->assertViewHas('report', function (array $r) {
                $rows = $r['financial']['rows'];
                [$second, $third] = ['2026-11-02', '2026-11-09'];

                return $r['financial']['unit'] === 'week'
                    && $rows['bed_nights']['values'][$second] === 10 && $rows['bed_nights']['total'] === 18
                    && $rows['conference_participants']['total'] === 40 && $rows['programme_participants']['values'][$third] === 25
                    && $rows['revenue_total']['values'][$second] === 166500.0 && $rows['revenue_total']['values'][$third] === 97500.0
                    && $rows['cost_hospitality']['total'] === 2000.0 && $rows['cost_total']['total'] === 27500.0
                    && $rows['net']['total'] === 236500.0;
            });

        $this->actingAs($head)->get(route('reports.show', $query + ['breakdown' => 'day']))->assertOk()
            ->assertViewHas('report', fn (array $r) => count($r['financial']['buckets']) === 30 && $r['financial']['rows']['revenue_catering']['values']['2026-11-04'] === 6500.0);

        $csv = $this->actingAs($head)->get(route('reports.export', ['format' => 'csv'] + $query))->assertOk()->getContent();
        $this->assertStringContainsString('"Total revenue (KES)",0,166500,97500,0,0,0,264000', $csv);
    }

    public function test_every_reporting_period_renders(): void
    {
        $head = $this->staffMember('head-of-housekeeping');
        foreach ([
            ['period' => 'daily', 'date' => '2026-11-03'], ['period' => 'weekly', 'week' => '2026-W45'], ['period' => 'monthly', 'month' => '2026-11'],
            ['period' => 'quarterly', 'year' => 2026, 'quarter' => 4], ['period' => 'half_yearly', 'year' => 2026, 'half' => 2],
            ['period' => 'annual', 'year' => 2026], ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-11-09'],
        ] as $period) {
            $this->actingAs($head)->get(route('reports.show', ['type' => 'consolidated'] + $period))->assertOk();
        }
        $this->actingAs($head)->get(route('reports.comparison'))->assertOk()->assertSee('Campus comparison');
        $this->actingAs($head)->get(route('reports.compliance'))->assertOk()->assertSee('Daily status');
        $this->actingAs($head)->get(route('dashboard', ['period' => 'this_month']))->assertOk()->assertSee('Management Dashboard')->assertSee('Reporting compliance');
    }

    public function test_campus_users_are_limited_to_their_campus_reports(): void
    {
        $housekeeper = $this->staffMember('campus-housekeeper', $this->campus('LK'));

        $this->actingAs($housekeeper)->get(route('reports.show', ['type' => 'comprehensive']))->assertForbidden();
        $this->actingAs($housekeeper)->get(route('reports.comparison'))->assertForbidden();
        $this->actingAs($housekeeper)->get(route('reports.show', ['type' => 'campus', 'campus_ids' => [$this->campus('MSA')->id]]))->assertForbidden();
        $this->actingAs($housekeeper)->get(route('reports.show', ['type' => 'campus', 'period' => 'this_month']))->assertOk()->assertSee('Lower Kabete Campus');
        $this->actingAs($housekeeper)->get(route('dashboard'))->assertOk()->assertDontSee('Management Dashboard');
    }

    private function tempFile(string $contents, string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ksg').'.'.$extension;
        file_put_contents($path, $contents);

        return $path;
    }
}
