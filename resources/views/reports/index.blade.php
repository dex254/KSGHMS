@extends('layouts.app')
@section('title', 'Reports')
@section('breadcrumbs')<x-crumb>Reports</x-crumb>@endsection
@section('content')
    <x-page-header title="Reports" subtitle="Generate reports for any period for which data exists. All figures come from submitted operational records." />

    @if ($errors->any())
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="GET" action="{{ route('reports.show') }}" class="space-y-5" data-period-filter>
        <x-form-section title="Report type" letter="1">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($types as $key => $label)
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-neutral-200 p-4 transition has-[:checked]:border-ksg-green has-[:checked]:bg-ksg-green-50">
                        <input type="radio" name="type" value="{{ $key }}" @checked(old('type', request('type', array_key_first($types))) === $key) class="mt-0.5 text-ksg-green focus:ring-ksg-lime">
                        <span>
                            <span class="block text-sm font-medium">{{ $label }}</span>
                            <span class="block text-xs text-neutral-500">{{ match ($key) {
                                'comprehensive' => 'All modules, comparison and compliance',
                                'consolidated' => 'Institution-wide totals for all modules',
                                'campus' => 'All modules for one campus',
                                'comparison' => 'Key indicators side by side per campus',
                                'compliance' => 'Required vs completed submissions',
                                default => 'Daily breakdown, totals, averages and records',
                            } }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </x-form-section>

        <x-form-section title="Reporting period" letter="2">
            <div class="flex flex-wrap items-end gap-3">
                <div class="w-full sm:w-56">
                    <label class="ksg-label text-xs" for="period_select">Period</label>
                    <select id="period_select" name="period" class="ksg-input mt-1">
                        @foreach (collect($periodOptions)->except(['today', 'yesterday', 'this_week', 'this_month']) as $key => $label)
                            <option value="{{ $key }}" @selected(request('period', 'monthly') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div data-period="daily"><label class="ksg-label text-xs" for="r_date">Date</label><input id="r_date" type="date" name="date" value="{{ today()->subDay()->toDateString() }}" class="ksg-input mt-1"></div>
                <div data-period="weekly"><label class="ksg-label text-xs" for="r_week">Week and year</label><input id="r_week" type="week" name="week" value="{{ today()->format('o-\WW') }}" class="ksg-input mt-1"></div>
                <div data-period="monthly"><label class="ksg-label text-xs" for="r_month">Month and year</label><input id="r_month" type="month" name="month" value="{{ today()->format('Y-m') }}" class="ksg-input mt-1"></div>
                <div data-period="quarterly half_yearly annual"><label class="ksg-label text-xs" for="r_year">Year</label><input id="r_year" type="number" name="year" min="2000" max="2100" value="{{ today()->year }}" class="ksg-input mt-1 w-28"></div>
                <div data-period="quarterly"><label class="ksg-label text-xs" for="r_q">Quarter</label>
                    <select id="r_q" name="quarter" class="ksg-input mt-1">
                        @foreach ([1 => 'January – March', 2 => 'April – June', 3 => 'July – September', 4 => 'October – December'] as $k => $l)<option value="{{ $k }}" @selected(today()->quarter === $k)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div data-period="quarterly"><label class="ksg-label text-xs" for="r_qs">or custom 3 months starting</label><input id="r_qs" type="month" name="quarter_start" class="ksg-input mt-1"></div>
                <div data-period="half_yearly"><label class="ksg-label text-xs" for="r_h">Half</label>
                    <select id="r_h" name="half" class="ksg-input mt-1"><option value="1">January – June</option><option value="2" @selected(today()->month > 6)>July – December</option></select>
                </div>
                <div data-period="half_yearly"><label class="ksg-label text-xs" for="r_hs">or custom 6 months starting</label><input id="r_hs" type="month" name="half_start" class="ksg-input mt-1"></div>
                <div data-period="custom"><label class="ksg-label text-xs" for="r_from">From date</label><input id="r_from" type="date" name="from" value="{{ today()->startOfMonth()->toDateString() }}" class="ksg-input mt-1"></div>
                <div data-period="custom"><label class="ksg-label text-xs" for="r_to">To date</label><input id="r_to" type="date" name="to" value="{{ today()->toDateString() }}" class="ksg-input mt-1"></div>
            </div>
        </x-form-section>

        <x-form-section title="Campuses" letter="3" description="Leave all unticked to include every campus you can access. Individual campus reports need exactly one campus.">
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($campuses as $campus)
                    <label class="flex items-center gap-3 rounded-lg border border-neutral-200 px-3 py-2.5 text-sm has-[:checked]:border-ksg-green has-[:checked]:bg-ksg-green-50">
                        <input type="checkbox" name="campus_ids[]" value="{{ $campus->id }}" class="rounded border-neutral-300 text-ksg-green focus:ring-ksg-lime">
                        {{ $campus->name }} @unless ($campus->is_active)<span class="text-xs text-neutral-500">(inactive)</span>@endunless
                    </label>
                @endforeach
            </div>
        </x-form-section>

        <button class="ksg-btn-primary">Generate report</button>
    </form>
@endsection
