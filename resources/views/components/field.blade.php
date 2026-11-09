{{-- Labelled form field with inline validation. --}}
@props([
    'name', 'label', 'type' => 'text', 'value' => null, 'required' => false, 'help' => null,
    'options' => null, 'placeholder' => null, 'rows' => 3, 'span' => null,
])
@php
    $id = 'f_'.str_replace(['.', '[', ']'], '_', $name);
    $dot = str_replace(['[', ']'], ['.', ''], $name);
    $error = $errors->first($dot);
    $current = old($dot, $value instanceof \BackedEnum ? $value->value : ($value instanceof \DateTimeInterface ? $value->format($type === 'time' ? 'H:i' : 'Y-m-d') : $value));
@endphp
<div data-field @class([$span])>
    <label for="{{ $id }}" class="ksg-label">
        {{ $label }} @if ($required)<span class="text-red-600" aria-hidden="true">*</span>@endif
    </label>
    <div class="mt-1.5">
        @if ($type === 'select')
            <select id="{{ $id }}" name="{{ $name }}" {{ $attributes->class('ksg-input') }} @if ($error) aria-invalid="true" data-server-invalid="true" @endif aria-describedby="{{ $id }}_help">
                @if ($placeholder !== false)<option value="">{{ $placeholder ?? 'Select…' }}</option>@endif
                @foreach ($options ?? [] as $optionValue => $optionLabel)
                    <option value="{{ $optionValue }}" @selected((string) $current === (string) $optionValue)>{{ $optionLabel }}</option>
                @endforeach
            </select>
        @elseif ($type === 'textarea')
            <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" {{ $attributes->class('ksg-input') }} @if ($error) aria-invalid="true" data-server-invalid="true" @endif placeholder="{{ $placeholder }}" aria-describedby="{{ $id }}_help">{{ $current }}</textarea>
        @else
            <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $current }}" {{ $attributes->except(['step'])->class('ksg-input') }}
                   @if ($type === 'number') inputmode="{{ $attributes->has('step') ? 'decimal' : 'numeric' }}" min="0" step="{{ $attributes->get('step', 1) }}" @endif
                   @if ($error) aria-invalid="true" data-server-invalid="true" @endif placeholder="{{ $placeholder }}" aria-describedby="{{ $id }}_help">
        @endif
    </div>
    <p class="mt-1 hidden text-xs font-medium text-amber-700" data-limit-warning></p>
    @if ($error)
        <p class="mt-1 text-xs font-medium text-red-700" id="{{ $id }}_help">{{ $error }}</p>
    @elseif ($help)
        <p class="mt-1 text-xs text-neutral-500" id="{{ $id }}_help">{{ $help }}</p>
    @endif
    {{ $slot }}
</div>
