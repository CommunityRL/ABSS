@use('App\Support\Format')
<x-layout :title="'Book for '.$customer->name">
    <a href="{{ route('admin.customers.show', $customer) }}" class="back-link">{{ $customer->name }}</a>
    <h1 class="page-title mb-2">Book for {{ $customer->name }}</h1>
    <p class="mb-6 text-stone-600">The same free times and rules as online booking. {{ $customer->name }} gets the usual confirmation message.</p>

    @unless ($customer->is_active)
        <p role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-red-900">This account is deactivated. Reactivate it before booking.</p>
    @endunless

    <form method="GET" action="{{ route('admin.customers.book', $customer) }}" class="card mb-6 grid gap-4 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
        <div>
            <label for="service" class="label">Service</label>
            <select id="service" name="service" class="input" required>
                <option value="">Choose…</option>
                @foreach ($services as $option)
                    <option value="{{ $option->id }}" @selected($service?->id === $option->id)>{{ $option->name }} ({{ $option->duration_minutes }} min)</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="employee" class="label">With</label>
            <select id="employee" name="employee" class="input" @disabled(! $service)>
                <option value="">{{ $service ? 'Choose…' : 'Choose a service first' }}</option>
                @foreach ($employees as $option)
                    <option value="{{ $option->id }}" @selected($employee?->id === $option->id)>{{ $option->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="date" class="label">Date</label>
            <input id="date" name="date" type="date" value="{{ $date }}" class="input"
                min="{{ Format::today() }}" max="{{ now(config('booking.timezone'))->addDays(config('booking.horizon_days'))->toDateString() }}">
        </div>
        <button type="submit" class="btn btn-secondary">Show times</button>
    </form>

    @if ($service && $employee)
        <section aria-labelledby="slots-heading">
            @include('bookings._date-strip', ['urlFor' => fn ($d) => route('admin.customers.book', [$customer, 'service' => $service->id, 'employee' => $employee->id, 'date' => $d])])
            <h2 id="slots-heading" class="mb-3 text-xl font-semibold">{{ $employee->name }}, {{ \Carbon\CarbonImmutable::parse($date)->format('l j F') }}</h2>
            @include('bookings._slot-picker', [
                'action' => route('admin.customers.bookings.store', $customer),
                'submitLabel' => 'Book for '.$customer->name,
                'hidden' => ['service_id' => $service->id, 'employee_id' => $employee->id],
                'withNote' => true,
            ])
        </section>
    @endif
</x-layout>
