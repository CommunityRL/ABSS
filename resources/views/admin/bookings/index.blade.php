@use('App\Support\Format')
@use('App\Enums\BookingStatus')
<x-layout title="Bookings">
    <h1 class="page-title">Bookings</h1>

    <form method="GET" action="{{ route('admin.bookings.index') }}" class="card mb-6 grid gap-4 sm:grid-cols-3">
        <div>
            <label for="from" class="label">From</label>
            <input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="input">
        </div>
        <div>
            <label for="to" class="label">To</label>
            <input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="input">
        </div>
        <div>
            <label for="status" class="label">Status</label>
            <select id="status" name="status" class="input">
                <option value="">Any</option>
                @foreach (BookingStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ str_replace('_', '-', $status->value) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="employee" class="label">Employee</label>
            <select id="employee" name="employee" class="input">
                <option value="">Any</option>
                @foreach ($employees as $employee)
                    <option value="{{ $employee->id }}" @selected((int) ($filters['employee'] ?? 0) === $employee->id)>{{ $employee->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="service" class="label">Service</label>
            <select id="service" name="service" class="input">
                <option value="">Any</option>
                @foreach ($services as $service)
                    <option value="{{ $service->id }}" @selected((int) ($filters['service'] ?? 0) === $service->id)>{{ $service->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="customer" class="label">Customer name or email</label>
            <input id="customer" name="customer" type="search" value="{{ $filters['customer'] ?? '' }}" class="input">
        </div>
        <div class="flex gap-3 sm:col-span-3">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="{{ route('admin.bookings.index') }}" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="table-wrap" tabindex="0">
        <table class="data-table">
            <thead><tr><th scope="col">#</th><th scope="col">When</th><th scope="col">Service</th><th scope="col">Employee</th><th scope="col">Customer</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
            <tbody>
                @forelse ($bookings as $booking)
                    <tr>
                        <td><a href="{{ route('bookings.show', $booking) }}" class="link">{{ $booking->id }}</a></td>
                        <td class="whitespace-nowrap">{{ Format::local($booking->starts_at_utc) }}</td>
                        <td>{{ $booking->service_name_snapshot }}</td>
                        <td>{{ $booking->employee->name }}</td>
                        <td><a href="{{ route('admin.customers.show', $booking->customer) }}" class="link">{{ $booking->customer->name }}</a><br><span class="muted">{{ $booking->customer->email }}</span></td>
                        <td><x-status :status="$booking->status" /></td>
                        <td class="whitespace-nowrap">
                            @if ($booking->status === BookingStatus::Confirmed)
                                @if ($booking->starts_at_utc->isPast())
                                    @foreach ([BookingStatus::Completed, BookingStatus::NoShow] as $outcome)
                                        <form method="POST" action="{{ route('admin.bookings.status', $booking) }}" class="inline">
                                            @csrf
                                            <input type="hidden" name="status" value="{{ $outcome->value }}">
                                            <button type="submit" class="btn btn-secondary btn-sm">{{ $outcome === BookingStatus::Completed ? 'Completed' : 'No-show' }}<span class="sr-only"> for booking #{{ $booking->id }}</span></button>
                                        </form>
                                    @endforeach
                                @else
                                    <form method="POST" action="{{ route('bookings.cancel', $booking) }}" class="inline" data-confirm="Cancel booking #{{ $booking->id }}?">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">Cancel<span class="sr-only"> booking #{{ $booking->id }}</span></button>
                                    </form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted">No bookings match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $bookings->links() }}</div>
</x-layout>
