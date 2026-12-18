{{-- Duration and price of a service, as two chips rather than one dotted string. --}}
@props(['minutes', 'cents'])
<span {{ $attributes->class('flex flex-wrap items-center gap-2') }}>
    <span class="chip">
        <svg viewBox="0 0 16 16" class="mr-1 size-3.5" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="8" cy="8" r="6.2"/><path d="M8 4.8V8l2.2 1.4" stroke-linecap="round"/></svg>{{ $minutes }} min
    </span>
    <span class="font-display text-base font-bold text-stone-900">{{ \App\Support\Format::money($cents) }}</span>
</span>
