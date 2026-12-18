@use('App\Support\Format')
<x-layout title="My appointments">
    <div class="mb-6 flex flex-wrap items-baseline justify-between gap-3">
        <h1 class="page-title mb-0">My appointments</h1>
        <p class="text-sm"><span class="text-stone-600">Your rating:</span> <x-stars :average="$rating['average']" :count="$rating['count']" /></p>
    </div>

    @if ($toMark->isNotEmpty())
        <section class="card mb-8 border-honey bg-honey-soft" aria-labelledby="to-mark-heading">
            <h2 id="to-mark-heading" class="mb-1 text-lg font-semibold">Finished sessions to mark</h2>
            <p class="mb-4 text-stone-700">Mark each session as soon as it ends. Customers can rate their visit once it is marked completed.</p>
            <ul class="menu">
                @foreach ($toMark as $booking)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('bookings.show', $booking) }}" class="font-semibold text-stone-900 hover:underline">{{ $booking->service_name_snapshot }} with {{ $booking->customer->name }}</a>
                            <p class="text-sm text-stone-600">{{ Format::local($booking->starts_at_utc) }}–{{ Format::local($booking->ends_at_utc, 'H:i') }}</p>
                        </div>
                        <div class="flex gap-2">
                            @foreach (['completed' => 'Completed', 'no_show' => 'No-show'] as $value => $label)
                                <form method="POST" action="{{ route('employee.bookings.status', $booking) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $value }}">
                                    <button type="submit" @class(['btn btn-sm', 'btn-primary' => $value === 'completed', 'btn-secondary' => $value !== 'completed'])>{{ $label }}<span class="sr-only"> for booking #{{ $booking->id }}</span></button>
                                </form>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <form method="GET" action="{{ route('employee.dashboard') }}" class="card mb-6 flex flex-wrap items-end gap-4">
        <div>
            <label for="from" class="label">From</label>
            <input id="from" name="from" type="date" value="{{ $from }}" class="input">
        </div>
        <div>
            <label for="to" class="label">To</label>
            <input id="to" name="to" type="date" value="{{ $to }}" class="input">
        </div>
        <button type="submit" class="btn btn-secondary">Show</button>
    </form>
    @error('to')<p class="-mt-4 mb-4 text-sm text-red-700">{{ $message }}</p>@enderror

    @if ($bookings->isEmpty())
        <p class="card muted">No appointments in this period.</p>
    @else
        @foreach ($bookings->groupBy(fn ($b) => Format::local($b->starts_at_utc, 'Y-m-d')) as $day => $dayBookings)
            @php($isToday = $day === Format::today())
            <section class="mb-8" aria-labelledby="day-{{ $day }}">
                <h2 id="day-{{ $day }}" class="mb-3 flex items-baseline gap-3 text-lg font-semibold">
                    {{ \Carbon\CarbonImmutable::parse($day)->format('l j F') }}
                    @if ($isToday)<span class="chip bg-honey text-stone-900">Today</span>@endif
                    <span class="text-sm font-normal text-stone-600">{{ trans_choice(':count appointment|:count appointments', $dayBookings->count()) }}</span>
                </h2>
                <ul @class(['menu', 'border-honey' => $isToday])>
                    @foreach ($dayBookings as $booking)
                        <li class="relative flex flex-wrap items-center gap-x-4 gap-y-1 hover:bg-stone-50">
                            <span class="w-28 font-display font-bold tabular-nums">{{ Format::local($booking->starts_at_utc, 'H:i') }}–{{ Format::local($booking->ends_at_utc, 'H:i') }}</span>
                            <a href="{{ route('bookings.show', $booking) }}" class="min-w-0 flex-1 after:absolute after:inset-0">
                                <span class="font-semibold text-stone-900">{{ $booking->service_name_snapshot }}</span>
                                <span class="text-stone-600">with {{ $booking->customer->name }}</span>
                                @if ($booking->customer_note)<span class="block truncate text-sm text-stone-600">Note: {{ $booking->customer_note }}</span>@endif
                            </a>
                            <x-status :status="$booking->status" />
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif

    @if ($comments->isNotEmpty())
        <section class="mt-10" aria-labelledby="comments-heading">
            <h2 id="comments-heading" class="mb-3 text-xl font-semibold">What customers said recently</h2>
            <ul class="menu">
                @foreach ($comments as $comment)
                    <li>
                        <p class="text-sm"><span class="star" aria-hidden="true">{{ str_repeat('★', $comment->stars) }}</span><span class="text-stone-500" aria-hidden="true">{{ str_repeat('☆', 5 - $comment->stars) }}</span>
                            <span class="sr-only">{{ $comment->stars }} out of 5</span>
                            <span class="ml-2 text-stone-600">{{ Format::local($comment->created_at, 'j F Y') }}</span></p>
                        <p class="mt-1 whitespace-pre-line">{{ $comment->comment }}</p>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layout>
