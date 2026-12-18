@use('App\Support\Format')
<x-layout title="Choose a time">
    <a href="{{ route('services.show', $service) }}" class="back-link">Back to {{ $service->name }}</a>
    <x-steps :current="3" />

    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <h1 class="page-title mb-0">{{ $service->name }}</h1>
        <x-service-facts :minutes="$service->duration_minutes" :cents="$service->price_cents" />
    </div>

    <form method="GET" action="{{ route('availability') }}" class="card mb-6 grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
        <input type="hidden" name="service" value="{{ $service->id }}">
        <div>
            <label for="employee" class="label">With</label>
            <select id="employee" name="employee" class="input" required>
                <option value="">Choose…</option>
                @foreach ($employees as $option)
                    <option value="{{ $option->id }}" @selected($employee?->id === $option->id)>{{ $option->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="date" class="label">Date</label>
            <input id="date" name="date" type="date" value="{{ $date }}" class="input" required
                min="{{ Format::today() }}" max="{{ now(config('booking.timezone'))->addDays(config('booking.horizon_days'))->toDateString() }}">
        </div>
        <button type="submit" class="btn btn-secondary">Show times</button>
    </form>

    @if ($employee)
        <section aria-labelledby="slots-heading">
            @include('bookings._date-strip', ['urlFor' => fn ($d) => route('availability', ['service' => $service->id, 'employee' => $employee->id, 'date' => $d])])
            <h2 id="slots-heading" class="mb-3 text-xl font-semibold">{{ $employee->name }}, {{ \Carbon\CarbonImmutable::parse($date)->format('l j F') }}</h2>
            @include('bookings._slot-picker', [
                'action' => route('bookings.store'),
                'submitLabel' => 'Confirm booking',
                'hidden' => ['service_id' => $service->id, 'employee_id' => $employee->id],
                'withNote' => true,
            ])
        </section>
    @endif
</x-layout>
