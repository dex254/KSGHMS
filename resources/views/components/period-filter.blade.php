{{-- Reporting period selector. Only the inputs for the chosen period are submitted. --}}
@props(['action', 'period' => null, 'campuses' => null, 'selectedCampuses' => [], 'multiple' => true, 'extra' => null, 'submit' => 'Apply'])
@php
    $q = request()->query();
    $value = $q['period'] ?? ($period?->type === 'custom' ? 'custom' : null) ?? 'this_month';
@endphp
<form method="GET" action="{{ $action }}" data-period-filter {{ $attributes->class('ksg-card flex flex-wrap items-end gap-3 p-4') }}>
    <div class="w-full sm:w-52">
        <label class="ksg-label text-xs" for="period_select">Reporting period</label>
        <select id="period_select" name="period" class="ksg-input mt-1 py-2">
            @foreach (\App\Services\Reporting\PeriodResolver::OPTIONS as $key => $label)
                <option value="{{ $key }}" @selected($value === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div data-period="daily" class="w-full sm:w-44">
        <label class="ksg-label text-xs" for="p_date">Date</label>
        <input id="p_date" type="date" name="date" value="{{ $q['date'] ?? today()->toDateString() }}" class="ksg-input mt-1 py-2">
    </div>
    <div data-period="weekly" class="w-full sm:w-44">
        <label class="ksg-label text-xs" for="p_week">Week</label>
        <input id="p_week" type="week" name="week" value="{{ $q['week'] ?? today()->format('o-\WW') }}" class="ksg-input mt-1 py-2">
    </div>
    <div data-period="monthly" class="w-full sm:w-44">
        <label class="ksg-label text-xs" for="p_month">Month</label>
        <input id="p_month" type="month" name="month" value="{{ $q['month'] ?? today()->format('Y-m') }}" class="ksg-input mt-1 py-2">
    </div>
    <div data-period="quarterly half_yearly annual" class="w-full sm:w-28">
        <label class="ksg-label text-xs" for="p_year">Year</label>
        <input id="p_year" type="number" name="year" min="2000" max="2100" value="{{ $q['year'] ?? today()->year }}" class="ksg-input mt-1 py-2">
    </div>
    <div data-period="quarterly" class="w-full sm:w-44">
        <label class="ksg-label text-xs" for="p_quarter">Quarter</label>
        <select id="p_quarter" name="quarter" class="ksg-input mt-1 py-2">
            @foreach ([1 => 'Q1 · Jan – Mar', 2 => 'Q2 · Apr – Jun', 3 => 'Q3 · Jul – Sep', 4 => 'Q4 · Oct – Dec'] as $k => $l)
                <option value="{{ $k }}" @selected((int) ($q['quarter'] ?? today()->quarter) === $k)>{{ $l }}</option>
            @endforeach
        </select>
    </div>
    <div data-period="quarterly" class="w-full sm:w-48">
        <label class="ksg-label text-xs" for="p_qs">or custom 3 months from</label>
        <input id="p_qs" type="month" name="quarter_start" value="{{ $q['quarter_start'] ?? '' }}" class="ksg-input mt-1 py-2">
    </div>
    <div data-period="half_yearly" class="w-full sm:w-44">
        <label class="ksg-label text-xs" for="p_half">Half</label>
        <select id="p_half" name="half" class="ksg-input mt-1 py-2">
            <option value="1" @selected(($q['half'] ?? (today()->month <= 6 ? 1 : 2)) == 1)>January – June</option>
            <option value="2" @selected(($q['half'] ?? (today()->month <= 6 ? 1 : 2)) == 2)>July – December</option>
        </select>
    </div>
    <div data-period="half_yearly" class="w-full sm:w-48">
        <label class="ksg-label text-xs" for="p_hs">or custom 6 months from</label>
        <input id="p_hs" type="month" name="half_start" value="{{ $q['half_start'] ?? '' }}" class="ksg-input mt-1 py-2">
    </div>
    <div data-period="custom" class="w-full sm:w-44">
        <label class="ksg-label text-xs" for="p_from">From date</label>
        <input id="p_from" type="date" name="from" value="{{ $q['from'] ?? $period?->from->toDateString() }}" class="ksg-input mt-1 py-2">
    </div>
    <div data-period="custom" class="w-full sm:w-44">
        <label class="ksg-label text-xs" for="p_to">To date</label>
        <input id="p_to" type="date" name="to" value="{{ $q['to'] ?? $period?->to->toDateString() }}" class="ksg-input mt-1 py-2">
    </div>
    @if ($campuses && $campuses->count() > 1)
        <div class="w-full sm:w-64">
            @if ($multiple)
                @php $chosen = array_map('intval', (array) $selectedCampuses); @endphp
                <span class="ksg-label text-xs">Campuses</span>
                <details class="relative mt-1" data-dropdown>
                    <summary class="ksg-input flex cursor-pointer list-none items-center justify-between py-2 [&::-webkit-details-marker]:hidden">
                        <span class="truncate">{{ $chosen ? $campuses->whereIn('id', $chosen)->pluck('name')->join(', ') : 'All campuses' }}</span>
                        <svg class="h-4 w-4 shrink-0 text-neutral-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                    </summary>
                    <div class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-xl border border-neutral-200 bg-white p-2 shadow-lg">
                        <p class="px-2 pb-1 text-[11px] text-neutral-500">Leave all unticked for all campuses</p>
                        @foreach ($campuses as $c)
                            <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-neutral-50">
                                <input type="checkbox" name="campus_ids[]" value="{{ $c->id }}" @checked(in_array($c->id, $chosen, true)) class="rounded border-neutral-300 text-ksg-green focus:ring-ksg-lime">
                                {{ $c->name }}
                            </label>
                        @endforeach
                    </div>
                </details>
            @else
                <label class="ksg-label text-xs" for="p_campus">Campus</label>
                <select id="p_campus" name="campus_id" class="ksg-input mt-1 py-2">
                    <option value="">All my campuses</option>
                    @foreach ($campuses as $c)
                        <option value="{{ $c->id }}" @selected((int) request('campus_id') === $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            @endif
        </div>
    @endif
    {{ $extra }}
    <button type="submit" class="ksg-btn-primary">{{ $submit }}</button>
    @if ($period)
        <p class="w-full text-xs text-neutral-500">Showing <span class="font-medium text-neutral-700">{{ $period->label }}</span></p>
    @endif
</form>
