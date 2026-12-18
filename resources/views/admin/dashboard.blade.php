@use('App\Support\Format')
@use('App\Enums\BookingStatus')
<x-layout title="Admin">
    <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title mb-1">Today</h1>
            <p class="text-stone-600">{{ now(config('booking.timezone'))->format('l j F Y') }}</p>
        </div>
        <dl class="flex gap-3 text-sm">
            <div class="card px-4 py-3 sm:px-5"><dt class="text-stone-600">Today</dt><dd class="font-display text-2xl font-bold">{{ $today->where('status', BookingStatus::Confirmed)->count() }}</dd></div>
            <div class="card px-4 py-3 sm:px-5"><dt class="text-stone-600">Next 7 days</dt><dd class="font-display text-2xl font-bold">{{ $upcomingWeek }}</dd></div>
            <div @class(['card px-4 py-3 sm:px-5', 'border-honey bg-honey-soft' => $awaitingCount > 0])><dt class="text-stone-600">Need outcome</dt><dd class="font-display text-2xl font-bold">{{ $awaitingCount }}</dd></div>
        </dl>
    </div>

    @if ($awaitingCount > 0)
        <section class="mb-10" aria-labelledby="awaiting-heading">
            <h2 id="awaiting-heading" class="mb-1 text-xl font-semibold">Waiting for an outcome</h2>
            <p class="muted mb-3">These appointments are over. Record whether the customer came, so reports stay correct.</p>
            <ul class="menu">
                @foreach ($awaiting as $booking)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('bookings.show', $booking) }}" class="font-semibold text-stone-900 hover:underline">{{ $booking->service_name_snapshot }}, {{ $booking->customer->name }}</a>
                            <p class="text-sm text-stone-600">{{ Format::local($booking->starts_at_utc) }} with {{ $booking->employee->name }}</p>
                        </div>
                        <div class="flex gap-2">
                            @foreach ([BookingStatus::Completed, BookingStatus::NoShow] as $outcome)
                                <form method="POST" action="{{ route('admin.bookings.status', $booking) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $outcome->value }}">
                                    <button type="submit" class="btn btn-secondary btn-sm">{{ $outcome === BookingStatus::Completed ? 'Completed' : 'No-show' }}<span class="sr-only"> for booking #{{ $booking->id }}</span></button>
                                </form>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($awaitingCount > $awaiting->count())
                <p class="mt-3 text-sm"><a href="{{ route('admin.bookings.index', ['status' => 'confirmed', 'to' => Format::today()]) }}" class="link">See all {{ $awaitingCount }}</a></p>
            @endif
        </section>
    @endif

    <section class="mb-10" aria-labelledby="today-heading">
        <h2 id="today-heading" class="mb-3 text-xl font-semibold">Appointments today</h2>
        @if ($today->isEmpty())
            <p class="card muted">No appointments today.</p>
        @else
            <ul class="menu">
                @foreach ($today as $booking)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-1">
                        <span class="w-24 font-display font-bold tabular-nums">{{ Format::local($booking->starts_at_utc, 'H:i') }}–{{ Format::local($booking->ends_at_utc, 'H:i') }}</span>
                        <a href="{{ route('bookings.show', $booking) }}" class="min-w-0 flex-1 hover:underline">
                            <span class="font-semibold">{{ $booking->service_name_snapshot }}</span>
                            <span class="text-stone-600">· {{ $booking->customer->name }} with {{ $booking->employee->name }}</span>
                        </a>
                        <x-status :status="$booking->status" />
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layout>
