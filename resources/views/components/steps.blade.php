{{-- Booking progress (UC-01 is a real sequence: service, then employee, then time). --}}
@props(['current'])
<nav aria-label="Booking progress" class="mb-6">
    <ol class="flex items-center gap-2 text-sm">
        @foreach (['Service', 'Employee', 'Time'] as $i => $step)
            @php($n = $i + 1)
            <li class="flex items-center gap-2" @if ($n === $current) aria-current="step" @endif>
                @if ($i > 0)<span class="h-px w-4 bg-stone-300 sm:w-8" aria-hidden="true"></span>@endif
                <span @class([
                    'grid size-6 place-items-center rounded-full text-xs font-bold',
                    'bg-teal-700 text-white' => $n < $current,
                    'bg-honey text-stone-900 ring-2 ring-honey/40' => $n === $current,
                    'bg-stone-200 text-stone-600' => $n > $current,
                ])>
                    @if ($n < $current)
                        <svg viewBox="0 0 12 12" class="size-3" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m2.5 6 2.5 2.5 4.5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span class="sr-only">Done:</span>
                    @else
                        {{ $n }}
                    @endif
                </span>
                <span @class(['font-semibold text-stone-900' => $n === $current, 'text-stone-600' => $n !== $current])>{{ $step }}</span>
            </li>
        @endforeach
    </ol>
</nav>
