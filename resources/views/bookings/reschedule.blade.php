@use('App\Support\Format')
<x-layout title="Reschedule">
    <a href="{{ route('bookings.show', $booking) }}" class="back-link">Back to booking #{{ $booking->id }}</a>
    <h1 class="page-title mb-2">{{ auth()->id() === $booking->customer_id ? 'Move your booking' : 'Move '.$booking->customer->name."'s booking" }}</h1>
    <p class="mb-6 text-stone-600">
        {{ $booking->service_name_snapshot }} ({{ $booking->duration_minutes_snapshot }} min) with {{ $booking->employee->name }},
        now on <span class="font-semibold text-stone-900">{{ Format::local($booking->starts_at_utc) }}</span>.
    </p>

    <form method="GET" action="{{ route('bookings.reschedule', $booking) }}" class="card mb-6 flex flex-wrap items-end gap-4">
        <div>
            <label for="date" class="label">New date</label>
            <input id="date" name="date" type="date" value="{{ $date }}" class="input" required
                min="{{ Format::today() }}" max="{{ now(config('booking.timezone'))->addDays(config('booking.horizon_days'))->toDateString() }}">
        </div>
        <button type="submit" class="btn btn-secondary">Show times</button>
    </form>

    @include('bookings._date-strip', ['employee' => $booking->employee, 'urlFor' => fn ($d) => route('bookings.reschedule', [$booking, 'date' => $d])])
    @include('bookings._slot-picker', [
        'action' => route('bookings.reschedule', $booking),
        'submitLabel' => 'Move booking to this time',
    ])
</x-layout>
