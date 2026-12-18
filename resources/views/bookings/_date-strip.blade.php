{{--
    Seven-day strip for quick date changes (the date field next to it reaches the rest of the horizon).
    Expects $date (Y-m-d, Riga), $urlFor (fn (string $date): string) and $employee; weekdays without
    weekly working hours are shown as closed instead of as links to an empty page.
--}}
@php
    $tz = config('booking.timezone');
    $today = \Carbon\CarbonImmutable::today($tz);
    $selected = \Carbon\CarbonImmutable::parse($date, $tz);
    $last = $today->addDays(config('booking.horizon_days'));
    $first = $selected->gt($today->addDays(6)) ? $selected->subDays(3) : $today;
    $workDays = $employee->weeklyAvailabilities()->pluck('weekday')->unique()->all();
    $days = collect(range(0, 6))->map(fn ($i) => $first->addDays($i))->filter(fn ($d) => $d->lte($last));
@endphp
<ul class="mb-6 grid grid-cols-7 gap-1.5 sm:gap-2" aria-label="Pick a day">
    @foreach ($days as $day)
        @php($isSelected = $day->isSameDay($selected))
        @php($closed = ! in_array($day->dayOfWeekIso, $workDays))
        <li>
            @if ($closed && ! $isSelected)
                <span class="flex flex-col items-center rounded-xl border border-dashed border-stone-300 py-2 text-center text-stone-600">
                    <span class="text-[0.7rem] font-medium">{{ $day->isSameDay($today) ? 'Today' : $day->format('D') }}</span>
                    <span class="font-display text-lg font-bold leading-tight">{{ $day->format('j') }}<span class="sr-only"> {{ $day->format('F') }}, closed</span></span>
                </span>
            @else
                <a href="{{ $urlFor($day->toDateString()) }}" @if ($isSelected) aria-current="date" @endif
                    @class([
                        'flex flex-col items-center rounded-xl border py-2 text-center transition-colors',
                        'border-teal-700 bg-teal-700 text-white' => $isSelected,
                        'border-stone-200 bg-white text-stone-800 hover:border-teal-400' => ! $isSelected,
                    ])>
                    <span class="text-[0.7rem] font-medium">{{ $day->isSameDay($today) ? 'Today' : $day->format('D') }}</span>
                    <span class="font-display text-lg font-bold leading-tight">{{ $day->format('j') }}<span class="sr-only"> {{ $day->format('F') }}</span></span>
                </a>
            @endif
        </li>
    @endforeach
</ul>
