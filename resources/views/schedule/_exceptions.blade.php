{{-- Upcoming exceptions with an add form. Expects: $exceptions, $storeAction. --}}
@use('App\Support\Format')
<section class="card" aria-labelledby="exceptions-heading">
    <h2 id="exceptions-heading" class="mb-3 text-lg font-semibold">Unavailability</h2>

    @if ($exceptions->isEmpty())
        <p class="muted mb-4">No upcoming unavailability.</p>
    @else
        <ul class="mb-4 divide-y divide-stone-100">
            @foreach ($exceptions as $exception)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>
                        {{ $exception->exception_date->format('D d.m.Y') }},
                        {{ Format::time($exception->start_time) }}–{{ Format::time($exception->end_time) }}
                        @if ($exception->reason) <span class="muted">· {{ $exception->reason }}</span> @endif
                    </span>
                    <form method="POST" action="{{ route('exceptions.destroy', $exception) }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-secondary btn-sm">Remove<span class="sr-only"> unavailability on {{ $exception->exception_date->format('d.m.Y') }}</span></button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ $storeAction }}" class="grid gap-3 sm:grid-cols-2">
        @csrf
        <h3 class="font-medium sm:col-span-2">Add unavailability</h3>
        <x-field bag="exception" name="exception_date" label="Date" type="date" :min="Format::today()" required />
        <x-field bag="exception" name="reason" label="Reason (optional)" maxlength="160" />
        <x-field bag="exception" name="start_time" label="From" type="time" step="900" min="06:00" max="22:00" value="06:00" required />
        <x-field bag="exception" name="end_time" label="Until" type="time" step="900" min="06:00" max="22:00" value="22:00" required />
        <p class="muted sm:col-span-2">Use 06:00–22:00 for a whole day. Times are rejected if they overlap a confirmed booking.</p>
        <div class="sm:col-span-2"><button type="submit" class="btn btn-primary">Add unavailability</button></div>
    </form>
</section>
