@extends('layouts.app')
@section('title', 'Operational categories')
@section('breadcrumbs')
    <x-crumb :href="route('admin.settings.edit')">System Settings</x-crumb>
    <x-crumb>Categories</x-crumb>
@endsection
@section('content')
    <x-page-header title="Operational categories" :subtitle="$module->categoryLabel().' used on the '.strtolower($module->label()).' forms. Retired categories stay on historical records.'" />
    <nav class="mb-4 flex flex-wrap gap-1" aria-label="Module">
        @foreach (\App\Enums\OperationalModule::cases() as $m)
            <a href="{{ route('admin.categories.index', ['module' => $m->value]) }}" @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-ksg-green text-white' => $m === $module, 'bg-white text-neutral-700 ring-1 ring-neutral-200 hover:bg-neutral-50' => $m !== $module])>{{ $m->categoryLabel() }}</a>
        @endforeach
    </nav>
    <section class="ksg-card">
        <ul class="divide-y divide-neutral-100">
            @foreach ($categories as $category)
                <li class="px-5 py-3">
                    <form method="POST" action="{{ route('admin.categories.update', $category) }}" class="grid items-end gap-3 sm:grid-cols-[1fr_1fr_6rem_auto_auto]">
                        @csrf @method('PUT')
                        <div><label class="ksg-label text-xs" for="n{{ $category->id }}">Name</label><input id="n{{ $category->id }}" name="name" value="{{ $category->name }}" class="ksg-input mt-1 py-2"></div>
                        <div><label class="ksg-label text-xs" for="d{{ $category->id }}">Description</label><input id="d{{ $category->id }}" name="description" value="{{ $category->description }}" class="ksg-input mt-1 py-2"></div>
                        <div><label class="ksg-label text-xs" for="s{{ $category->id }}">Order</label><input id="s{{ $category->id }}" type="number" name="sort_order" value="{{ $category->sort_order }}" class="ksg-input mt-1 py-2"></div>
                        <label class="flex items-center gap-2 pb-2.5 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($category->is_active) class="rounded border-neutral-300 text-ksg-green">Active</label>
                        <button class="ksg-btn-secondary">Save</button>
                    </form>
                </li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('admin.categories.store') }}" class="grid items-end gap-3 border-t border-neutral-200 bg-ksg-cream px-5 py-4 sm:grid-cols-[1fr_1fr_6rem_auto]">
            @csrf <input type="hidden" name="module" value="{{ $module->value }}">
            <x-field name="name" label="New category" required />
            <x-field name="description" label="Description" />
            <x-field type="number" name="sort_order" label="Order" />
            <button class="ksg-btn-primary">Add</button>
        </form>
    </section>
@endsection
