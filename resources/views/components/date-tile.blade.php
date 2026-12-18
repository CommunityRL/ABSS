{{-- Calendar-page tile for a booking start (Riga time). Decorative: the full date is always written out next to it. --}}
@props(['at', 'muted' => false])
@php($local = $at->setTimezone(config('booking.timezone')))
<div aria-hidden="true" @class([
    'flex w-14 shrink-0 flex-col items-center overflow-hidden rounded-xl border text-center leading-none',
    'border-stone-200 bg-stone-50 text-stone-600' => $muted,
    'border-teal-200 bg-white text-stone-900' => ! $muted,
])>
    <span @class(['w-full py-1 text-[0.65rem] font-semibold', 'bg-stone-200 text-stone-600' => $muted, 'bg-teal-700 text-white' => ! $muted])>{{ $local->format('M') }}</span>
    <span class="pt-1.5 font-display text-xl font-bold">{{ $local->format('j') }}</span>
    <span class="pb-1.5 pt-0.5 text-[0.65rem] font-medium">{{ $local->format('D') }}</span>
</div>
