<?php

namespace Tests\Feature;

use App\Enums\OperationalModule;
use App\Models\CateringDailyRecord;
use App\Models\HousekeepingDailyRecord;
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
        $this->assertSame(['Executive Summary', 'Catering', 'Housekeeping', 'Hospitality', 'Conferences', 'Daily Breakdown', 'Campus Comparison', 'Reporting Compliance'], $book->getSheetNames());

        $pdf = $this->actingAs($head)->get(route('reports.export', ['format' => 'pdf'] + $query))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $csv = $this->actingAs($head)->get(route('reports.export', ['format' => 'csv', 'type' => 'catering', 'period' => 'monthly', 'month' => '2026-11']))->assertOk();
        $this->assertStringContainsString('Lower Kabete Campus', $csv->getContent());
        $this->assertStringNotContainsString('999', $csv->getContent());

        $this->assertDatabaseHas('audit_logs', ['action' => 'report_downloaded', 'user_id' => $head->id]);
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
