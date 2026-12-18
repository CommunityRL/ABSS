{{-- Booking status badge; the text itself carries the meaning, colour only supports it. --}}
@props(['status'])
@php
    [$classes, $dot] = match ($status) {
        \App\Enums\BookingStatus::Confirmed => ['bg-teal-50 text-teal-800 ring-teal-200', 'bg-teal-600'],
        \App\Enums\BookingStatus::Completed => ['bg-stone-100 text-stone-700 ring-stone-200', 'bg-stone-500'],
        \App\Enums\BookingStatus::Cancelled => ['bg-white text-stone-600 ring-stone-300', 'bg-stone-300'],
        \App\Enums\BookingStatus::NoShow => ['bg-red-50 text-red-800 ring-red-200', 'bg-red-600'],
    };
@endphp
<span {{ $attributes->class(['inline-flex w-fit items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 ring-inset', $classes]) }}>
    <span class="size-1.5 rounded-full {{ $dot }}" aria-hidden="true"></span>{{ ucfirst(str_replace('_', '-', $status->value)) }}
</span>
