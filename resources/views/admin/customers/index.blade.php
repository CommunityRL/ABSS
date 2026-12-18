@use('App\Support\Format')
<x-layout title="Customers">
    <h1 class="page-title">Customers</h1>

    <form method="GET" action="{{ route('admin.customers.index') }}" class="card mb-6 flex flex-wrap items-end gap-4" role="search">
        <div class="min-w-56 flex-1">
            <label for="q" class="label">Name, email or phone</label>
            <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="input">
        </div>
        <div>
            <label for="state" class="label">Account</label>
            <select id="state" name="state" class="input">
                <option value="">Any</option>
                <option value="active" @selected(($filters['state'] ?? '') === 'active')>Active</option>
                <option value="inactive" @selected(($filters['state'] ?? '') === 'inactive')>Deactivated</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Search</button>
        @if (array_filter($filters))<a href="{{ route('admin.customers.index') }}" class="btn btn-secondary">Reset</a>@endif
    </form>

    <p class="muted mb-3">{{ trans_choice(':count customer|:count customers', $customers->total()) }}</p>
    <div class="table-wrap" tabindex="0">
        <table class="data-table">
            <caption class="sr-only">Customer accounts</caption>
            <thead>
                <tr>
                    <th scope="col">Customer</th>
                    <th scope="col">Phone</th>
                    <th scope="col">Joined</th>
                    <th scope="col" class="text-right">Upcoming</th>
                    <th scope="col" class="text-right">All bookings</th>
                    <th scope="col" class="text-right">No-shows</th>
                    <th scope="col">Account</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($customers as $customer)
                    <tr>
                        <td>
                            <a href="{{ route('admin.customers.show', $customer) }}" class="link">{{ $customer->name }}</a>
                            <span class="block text-stone-600">{{ $customer->email }}</span>
                        </td>
                        <td class="whitespace-nowrap">{{ $customer->phone ?? '–' }}</td>
                        <td class="whitespace-nowrap">{{ Format::local($customer->created_at, 'd.m.Y') }}</td>
                        <td class="text-right tabular-nums">{{ $customer->upcoming_count }}</td>
                        <td class="text-right tabular-nums">{{ $customer->bookings_count }}</td>
                        <td @class(['text-right tabular-nums', 'font-semibold text-red-700' => $customer->no_show_count > 0])>{{ $customer->no_show_count }}</td>
                        <td>@include('admin.customers._state', ['customer' => $customer])</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted">No customers match this search.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $customers->links() }}</div>
</x-layout>
