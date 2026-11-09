@php $c = $report['compliance']; @endphp
<section class="ksg-card" aria-labelledby="sec-compliance">
    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
        <h2 id="sec-compliance" class="text-lg font-semibold">Reporting compliance</h2>
        <div class="flex flex-wrap gap-3 text-xs text-neutral-600">
            <x-compliance-dot indicator="green" label="Fully compliant" /><x-compliance-dot indicator="amber" label="Partial or late" />
            <x-compliance-dot indicator="red" label="Missing" /><x-compliance-dot indicator="grey" label="Not yet due / not applicable" />
        </div>
    </div>
    <div class="grid grid-cols-2 gap-3 border-t border-neutral-100 px-5 py-4 md:grid-cols-5">
        <x-stat label="Overall compliance" :value="$c['overall']['percentage'] === null ? 'n/a' : $c['overall']['percentage'].'%'" :tone="$c['overall']['indicator']" />
        <x-stat label="Required submissions" :value="$c['overall']['required']" />
        <x-stat label="Completed" :value="$c['overall']['complete']" />
        <x-stat label="Late" :value="$c['overall']['late']" tone="amber" />
        <x-stat label="Missing" :value="$c['overall']['missing']" tone="red" />
    </div>
    <p class="px-5 pb-3 text-xs text-neutral-500">Compliance = completed required submissions ÷ total required submissions × 100, counted across the whole period (not an average of daily percentages). Optional reports are never counted as missing.</p>
    <div class="ksg-table-wrap">
        <table class="ksg-table">
            <thead><tr><th>Campus</th>@foreach ($c['modules'] as $m)<th class="text-center">{{ $m->label() }}</th>@endforeach<th class="text-right">Overall</th></tr></thead>
            <tbody>
            @foreach ($report['campuses'] as $campus)
                <tr>
                    <td class="whitespace-nowrap font-medium">{{ $campus->name }}</td>
                    @foreach ($c['modules'] as $m)
                        @php $s = $c['by_campus_module'][$campus->id][$m->value] ?? null; @endphp
                        <td class="text-center">
                            @if (! $s || $s['required'] === 0)
                                <span class="text-xs text-neutral-400">Not required</span>
                            @else
                                <x-compliance-dot :indicator="$s['indicator']" :label="$s['percentage'].'%'" />
                                <span class="block text-[11px] text-neutral-500">{{ $s['complete'] }}/{{ $s['required'] }}@if ($s['late']) · {{ $s['late'] }} late @endif</span>
                            @endif
                        </td>
                    @endforeach
                    @php $o = $c['by_campus'][$campus->id] ?? null; @endphp
                    <td class="text-right"><x-compliance-dot :indicator="$o['indicator'] ?? 'grey'" :label="($o['percentage'] ?? null) === null ? 'n/a' : $o['percentage'].'%'" /></td>
                </tr>
            @endforeach
            @php $byModule = $c['by_module']; @endphp
            <tr class="bg-ksg-cream font-semibold">
                <td>All campuses</td>
                @foreach ($c['modules'] as $m)<td class="text-center">{{ ($byModule[$m->value]['percentage'] ?? null) === null ? '—' : $byModule[$m->value]['percentage'].'%' }}</td>@endforeach
                <td class="text-right">{{ $c['overall']['percentage'] === null ? 'n/a' : $c['overall']['percentage'].'%' }}</td>
            </tr>
            </tbody>
        </table>
    </div>

    @if ($c['days']->count() <= 62)
        <h3 class="border-t border-neutral-100 px-5 pb-2 pt-4 text-sm font-semibold">Daily status</h3>
        <div class="ksg-table-wrap pb-4">
            <table class="text-xs">
                <thead><tr>
                    <th class="sticky left-0 bg-white px-3 py-2 text-left font-semibold">Campus / module</th>
                    @foreach ($c['days'] as $day)<th class="px-1 py-2 text-center font-medium text-neutral-500" title="{{ $day->format('l j M Y') }}">{{ $day->format('d') }}<br>{{ $day->format('D')[0] }}</th>@endforeach
                </tr></thead>
                <tbody>
                @foreach ($report['campuses'] as $campus)
                    @foreach ($c['modules'] as $m)
                        @continue(collect($c['cells'][$campus->id][$m->value] ?? [])->every(fn ($s) => $s === \App\Enums\ComplianceStatus::NotApplicable))
                        <tr>
                            <td class="sticky left-0 whitespace-nowrap bg-white px-3 py-1">{{ $campus->code }} · {{ $m->label() }}</td>
                            @foreach ($c['cells'][$campus->id][$m->value] ?? [] as $date => $status)
                                <td class="p-0.5"><span class="flex h-6 w-6 items-center justify-center rounded ksg-cell-{{ $status->indicator() }}" title="{{ $date }}: {{ $status->label() }}">{{ $status->short() }}</span></td>
                            @endforeach
                        </tr>
                    @endforeach
                @endforeach
                </tbody>
            </table>
            <p class="px-5 pt-2 text-[11px] text-neutral-500">S submitted · L late · K locked · A amended · I incomplete (draft only) · M missing · · not yet due · – not applicable</p>
        </div>
    @endif
</section>
