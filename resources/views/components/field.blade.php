{{--
    Labelled input with its validation error linked for screen readers (NFR-12).
    'bag' selects a named error bag when two forms on one page share field names.
--}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'bag' => 'default'])
@php
    $fieldErrors = $errors->getBag($bag);
    $inputId = $bag === 'default' ? $name : $bag.'-'.$name;
    $errorId = $inputId.'-error';
@endphp
<div>
    <label for="{{ $inputId }}" class="label">{{ $label }}</label>
    <input id="{{ $inputId }}" name="{{ $name }}" type="{{ $type }}"
        @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
        @if ($fieldErrors->has($name)) aria-invalid="true" aria-describedby="{{ $errorId }}" @endif
        {{ $attributes->class(['input', 'border-red-700' => $fieldErrors->has($name)]) }}>
    @if ($fieldErrors->has($name))
        <p id="{{ $errorId }}" class="mt-1 text-sm text-red-700">{{ $fieldErrors->first($name) }}</p>
    @endif
</div>
