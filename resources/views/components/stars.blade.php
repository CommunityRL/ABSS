@props(['average' => null, 'count' => 0])
{{-- CR-10: an employee's average rating. The number is the information; the star is decoration. --}}
@if ($count > 0)
    <span {{ $attributes->class('inline-flex items-baseline gap-1 text-sm') }}>
        <span class="star" aria-hidden="true">★</span>
        <span class="font-semibold text-stone-900">{{ number_format((float) $average, 1) }}</span>
        <span class="text-stone-600">({{ $count }})</span>
        <span class="sr-only">out of 5, from {{ trans_choice(':count rating|:count ratings', $count) }}</span>
    </span>
@else
    <span {{ $attributes->class('text-sm text-stone-600') }}>No ratings yet</span>
@endif
