@use('App\Enums\BookingStatus')
<x-layout title="Reports">
    <h1 class="page-title">Booking report</h1>

    <form method="GET" action="{{ route('admin.reports') }}" class="card mb-6 flex flex-wrap items-end gap-4">
        <div>
            <label for="from" class="label">From</label>
            <input id="from" name="from" type="date" value="{{ $from }}" class="input">
        </div>
        <div>
            <label for="to" class="label">To</label>
            <input id="to" name="to" type="date" value="{{ $to }}" class="input">
        </div>
        <div>
            <label for="group" class="label">Group by</label>
            <select id="group" name="group" class="input">
                <option value="employee" @selected($group === 'employee')>Employee</option>
                <option value="service" @selected($group === 'service')>Service</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Show</button>
    </form>
    @error('to')<p class="-mt-4 mb-4 text-sm text-red-700">{{ $message }}</p>@enderror
    @if ($rows)
        <p class="mb-3 text-right text-sm"><a href="{{ route('admin.reports', ['from' => $from, 'to' => $to, 'group' => $group, 'format' => 'csv']) }}" class="link" download>Download CSV</a></p>
    @endif

    <div class="table-wrap" tabindex="0">
        <table class="data-table">
            <caption class="sr-only">Bookings starting between {{ $from }} and {{ $to }}, by {{ $group }}</caption>
            <thead>
                <tr>
                    <th scope="col">{{ ucfirst($group) }}</th>
                    @foreach (BookingStatus::cases() as $status)
                        <th scope="col" class="text-right">{{ ucfirst(str_replace('_', '-', $status->value)) }}</th>
                    @endforeach
                    <th scope="col" class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <th scope="row" class="font-normal">{{ $row['label'] }}</th>
                        @foreach (BookingStatus::cases() as $status)
                            <td class="text-right tabular-nums">{{ $row['counts'][$status->value] }}</td>
                        @endforeach
                        <td class="text-right font-medium tabular-nums">{{ $row['total'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">No bookings in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layout>
