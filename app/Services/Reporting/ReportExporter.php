<?php

namespace App\Services\Reporting;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Renders a ReportBuilder structure to Excel (.xlsx), PDF or CSV.
 */
class ReportExporter
{
    private const GREEN = '176B45';

    private const CREAM = 'F7F3EC';

    public function filename(array $report, string $extension): string
    {
        return Str::slug($report['title'].' '.$report['period']->from->toDateString().' '.$report['period']->to->toDateString()).'.'.$extension;
    }

    /** Excel workbook contents as a binary string. */
    public function excel(array $report): string
    {
        $book = new Spreadsheet;
        $book->getProperties()->setCreator(config('ksg.institution'))->setTitle($report['title']);

        $sheet = $book->getActiveSheet()->setTitle('Executive Summary');
        $row = $this->header($sheet, $report);
        $row = $this->table($sheet, $row, ReportBuilder::summaryHeadings($report), $report['summary']);

        if (isset($report['financial'])) {
            $sheet = $book->createSheet()->setTitle('Financial Summary');
            $row = $this->header($sheet, $report, 'Financial summary ('.strtolower($report['financial']['unit_label']).')');
            $this->table($sheet, $row, ...$this->financialTable($report['financial']));
        }

        $modules = ['catering' => 'Catering', 'housekeeping' => 'Housekeeping', 'hospitality' => 'Hospitality', 'conference' => 'Conferences'];
        foreach ($modules as $key => $title) {
            if (! in_array($key, $report['sections'], true)) {
                continue;
            }
            $section = $report[$key];
            $sheet = $book->createSheet()->setTitle($title);
            $row = $this->header($sheet, $report, $title);
            $row = $this->table($sheet, $row, ['Indicator', 'Total'], collect($section['metrics'])->map(fn ($label, $m) => [$label, $section['totals'][$m] ?? 0])->values()->all());
            $row++;
            $sheet->setCellValue("A{$row}", 'By campus')->getStyle("A{$row}")->getFont()->setBold(true);
            $row = $this->table($sheet, $row + 1, array_merge(['Campus', 'Reports'], array_values($section['metrics'])),
                collect($section['by_campus'])->map(fn ($c) => array_merge([$c['campus'], $c['reports']], collect($section['metrics'])->keys()->map(fn ($m) => $c[$m] ?? 0)->all()))->values()->all());
            $row++;
            $sheet->setCellValue("A{$row}", 'Detailed records')->getStyle("A{$row}")->getFont()->setBold(true);
            $this->table($sheet, $row + 1, array_values($section['columns']),
                collect($section['rows'])->map(fn ($r) => collect($section['columns'])->keys()->map(fn ($c) => $r[$c] ?? null)->all())->all());
        }

        if (array_intersect(['catering', 'housekeeping', 'hospitality', 'conference'], $report['sections']) && isset($report['catering'])) {
            $sheet = $book->createSheet()->setTitle('Daily Breakdown');
            $row = $this->header($sheet, $report, 'Breakdown by '.$report['period']->granularity());
            $rows = collect($report['buckets'])->map(fn ($label, $key) => [
                $label,
                $report['catering']['by_bucket'][$key]['total_participants'] ?? 0,
                $report['catering']['by_bucket'][$key]['total_staff'] ?? 0,
                $report['housekeeping']['by_bucket'][$key]['rooms_occupied'] ?? 0,
                $report['housekeeping']['by_bucket'][$key]['participant_rooms'] ?? 0,
                $report['housekeeping']['by_bucket'][$key]['staff_rooms'] ?? 0,
                $report['housekeeping']['by_bucket'][$key]['occupancy_rate'] ?? 0,
                $report['hospitality']['by_bucket'][$key]['total_beneficiaries'] ?? 0,
                $report['conference']['by_bucket'][$key]['conferences'] ?? 0,
                $report['conference']['by_bucket'][$key]['total_participants'] ?? 0,
                $report['catering']['by_bucket'][$key]['projected_cost'] ?? 0,
                $report['housekeeping']['by_bucket'][$key]['projected_revenue'] ?? 0,
                $report['hospitality']['by_bucket'][$key]['projected_cost'] ?? 0,
                $report['conference']['by_bucket'][$key]['projected_revenue'] ?? 0,
            ])->values()->all();
            $this->table($sheet, $row, ['Period', 'Participants fed', 'KSG staff fed', 'Rooms occupied', 'Participant rooms', 'Staff rooms', 'Occupancy %',
                'Hospitality beneficiaries', 'Conferences', 'Conference participants', 'Catering cost (KES)', 'Accommodation revenue (KES)',
                'Hospitality cost (KES)', 'Conference revenue (KES)'], $rows);
        }

        if (isset($report['comparison'])) {
            $sheet = $book->createSheet()->setTitle('Campus Comparison');
            $row = $this->header($sheet, $report, 'Campus comparison');
            $this->table($sheet, $row, ['Campus', 'Compliance %', 'Missing', 'Participants fed', 'Paid staff', 'Unpaid staff', 'Rooms occupied',
                'Participant rooms', 'Staff rooms', 'Occupancy %', 'Hospitality services', 'Hospitality guests', 'Conferences', 'Conference participants',
                'Catering cost (KES)', 'Accommodation revenue (KES)', 'Hospitality cost (KES)', 'Conference revenue (KES)'],
                collect($report['comparison'])->map(fn ($c) => [$c['campus'], $c['compliance'], $c['missing'], $c['participants_fed'], $c['paid_staff'],
                    $c['unpaid_staff'], $c['rooms_occupied'], $c['participant_rooms'], $c['staff_rooms'], $c['occupancy_rate'], $c['hospitality_services'],
                    $c['hospitality_guests'], $c['conferences'], $c['conference_participants'], $c['catering_cost'], $c['accommodation_revenue'],
                    $c['hospitality_cost'], $c['conference_revenue']])->all());
        }

        if (isset($report['compliance']) && in_array('compliance', $report['sections'], true)) {
            $this->complianceSheet($book->createSheet()->setTitle('Reporting Compliance'), $report);
        }

        foreach ($book->getAllSheets() as $ws) {
            foreach ($ws->getColumnIterator() as $column) {
                $ws->getColumnDimension($column->getColumnIndex())->setAutoSize(true);
            }
        }
        $book->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($book))->save('php://output');

        return (string) ob_get_clean();
    }

    public function pdf(array $report): string
    {
        return Pdf::loadView('reports.pdf', ['report' => $report])->setPaper('a4', 'landscape')->output();
    }

    /** CSV of the report's main detail table (or the summary for multi-module reports). */
    public function csv(array $report): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, [$report['title']]);
        fputcsv($handle, ['Period', $report['period']->label]);
        fputcsv($handle, ['Campuses', $report['campus_label']]);
        fputcsv($handle, ['Generated', $report['generated_at']->format('Y-m-d H:i')]);
        fputcsv($handle, []);

        $modules = array_values(array_intersect($report['sections'], ['catering', 'housekeeping', 'hospitality', 'conference']));
        if ($report['type'] === 'financial') {
            [$headings, $rows] = $this->financialTable($report['financial']);
            fputcsv($handle, $headings);
            foreach ($rows as $line) {
                fputcsv($handle, $line);
            }
        } elseif (count($modules) === 1) {
            $section = $report[$modules[0]];
            fputcsv($handle, array_values($section['columns']));
            foreach ($section['rows'] as $r) {
                fputcsv($handle, collect($section['columns'])->keys()->map(fn ($c) => $r[$c] ?? '')->all());
            }
        } elseif (isset($report['comparison'])) {
            fputcsv($handle, ['Campus', 'Compliance %', 'Participants fed', 'Rooms occupied', 'Occupancy %', 'Hospitality guests', 'Conferences', 'Conference participants',
                'Catering cost (KES)', 'Accommodation revenue (KES)', 'Hospitality cost (KES)', 'Conference revenue (KES)']);
            foreach ($report['comparison'] as $c) {
                fputcsv($handle, [$c['campus'], $c['compliance'], $c['participants_fed'], $c['rooms_occupied'], $c['occupancy_rate'], $c['hospitality_guests'], $c['conferences'], $c['conference_participants'],
                    $c['catering_cost'], $c['accommodation_revenue'], $c['hospitality_cost'], $c['conference_revenue']]);
            }
        } else {
            fputcsv($handle, ReportBuilder::summaryHeadings($report));
            foreach ($report['summary'] as $line) {
                fputcsv($handle, $line);
            }
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Financial summary as headings and rows: one column per period bucket plus the total.
     *
     * @param  array<string, mixed>  $financial
     * @return array{0: array<int, string>, 1: array<int, array<int, mixed>>}
     */
    private function financialTable(array $financial): array
    {
        $headings = array_merge(['Indicator'], array_values($financial['buckets']), ['TOTAL']);
        $rows = collect($financial['rows'])->map(fn (array $row) => array_merge(
            [$row['label'].($row['money'] ? ' (KES)' : '')],
            collect($financial['buckets'])->keys()->map(fn ($k) => $row['values'][$k] ?? 0)->all(),
            [$row['total']],
        ))->values()->all();

        return [$headings, $rows];
    }

    private function complianceSheet(Worksheet $sheet, array $report): void
    {
        $compliance = $report['compliance'];
        $row = $this->header($sheet, $report, 'Reporting compliance');
        $rows = [];
        foreach ($report['campuses'] as $campus) {
            foreach ($compliance['modules'] as $module) {
                $s = $compliance['by_campus_module'][$campus->id][$module->value] ?? null;
                if (! $s || $s['required'] === 0) {
                    continue;
                }
                $rows[] = [$campus->name, $module->label(), $s['required'], $s['complete'], $s['late'], $s['incomplete'], $s['missing'], $s['percentage']];
            }
        }
        $o = $compliance['overall'];
        $rows[] = ['All', 'All modules', $o['required'], $o['complete'], $o['late'], $o['incomplete'], $o['missing'], $o['percentage']];
        $row = $this->table($sheet, $row, ['Campus', 'Module', 'Required', 'Completed', 'Late', 'Incomplete', 'Missing', 'Compliance %'], $rows);

        if ($compliance['days']->count() <= 62) {
            $row++;
            $sheet->setCellValue("A{$row}", 'Daily status (S submitted, L late, K locked, A amended, I incomplete, M missing, · not yet due, – not applicable)')
                ->getStyle("A{$row}")->getFont()->setBold(true);
            $matrix = [];
            foreach ($report['campuses'] as $campus) {
                foreach ($compliance['modules'] as $module) {
                    $matrix[] = array_merge([$campus->name, $module->label()],
                        collect($compliance['cells'][$campus->id][$module->value] ?? [])->map(fn ($s) => $s->short())->values()->all());
                }
            }
            $this->table($sheet, $row + 1, array_merge(['Campus', 'Module'], $compliance['days']->map(fn ($d) => $d->format('d M'))->all()), $matrix);
        }
    }

    private function header(Worksheet $sheet, array $report, ?string $subtitle = null): int
    {
        $sheet->setCellValue('A1', config('ksg.institution'));
        $sheet->setCellValue('A2', $report['title'].($subtitle ? ' – '.$subtitle : ''));
        $sheet->setCellValue('A3', 'Reporting period: '.$report['period']->label);
        $sheet->setCellValue('A4', 'Campuses: '.$report['campus_label']);
        $sheet->setCellValue('A5', 'Generated: '.$report['generated_at']->format('j M Y H:i').' by '.$report['generated_by']);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB(self::GREEN);
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(12);

        return 7;
    }

    /** Writes a header row + data rows; returns the next free row. */
    private function table(Worksheet $sheet, int $row, array $headings, array $rows): int
    {
        $sheet->fromArray($headings, null, "A{$row}");
        $last = $sheet->getHighestColumn($row);
        $style = $sheet->getStyle("A{$row}:{$last}{$row}");
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::GREEN);

        $row++;
        foreach ($rows as $i => $data) {
            $sheet->fromArray(array_values($data), null, "A{$row}", true);
            if ($i % 2 === 1) {
                $sheet->getStyle("A{$row}:{$last}{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::CREAM);
            }
            $row++;
        }

        return $row + 1;
    }
}
