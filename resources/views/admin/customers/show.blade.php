@use('App\Support\Format')
@use('App\Enums\BookingStatus')
<x-layout :title="$customer->name">
    <a href="{{ route('admin.customers.index') }}" class="back-link">Customers</a>
    <div class="mb-6 flex flex-wrap items-center gap-4">
        <span class="grid size-14 place-items-center rounded-full bg-teal-100 font-display text-2xl font-bold text-teal-800" aria-hidden="true">{{ mb_strtoupper(mb_substr($customer->name, 0, 1)) }}</span>
        <div class="min-w-0 flex-1">
            <h1 class="page-title mb-1">{{ $customer->name }}</h1>
            <p class="text-stone-600">Customer since {{ Format::local($customer->created_at, 'j F Y') }}</p>
        </div>
        @include('admin.customers._state', ['customer' => $customer])
    </div>

    @if ($customer->anonymised_at)
        <p class="card mb-6 text-stone-700">This account was deleted on {{ Format::local($customer->anonymised_at, 'j F Y') }} at the customer's request. Personal details were removed; the bookings below are kept anonymously.</p>
    @else
    <div class="mb-6 flex flex-wrap gap-3">
        @if ($customer->is_active)
            <a href="{{ route('admin.customers.book', $customer) }}" class="btn btn-primary">Book for {{ $customer->name }}</a>
        @endif
        <a href="{{ route('admin.customers.edit', $customer) }}" class="btn btn-secondary">Edit details</a>
        <form method="POST" action="{{ route('admin.customers.password-reset', $customer) }}" data-confirm="Send a password reset link to {{ $customer->email }}?">
            @csrf
            <button type="submit" class="btn btn-secondary">Send password reset link</button>
        </form>
        <a href="{{ route('admin.customers.export', $customer) }}" class="btn btn-secondary" download>Export data</a>
    </div>
    @endif

    <div class="mb-10 grid gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <dl class="card grid gap-x-8 gap-y-3 sm:grid-cols-[max-content_1fr]">
            <dt class="text-sm font-semibold text-stone-600">Email</dt><dd class="break-all"><a href="mailto:{{ $customer->email }}" class="link">{{ $customer->email }}</a></dd>
            <dt class="text-sm font-semibold text-stone-600">Phone</dt><dd>{{ $customer->phone ?? 'Not given' }}</dd>
            <dt class="text-sm font-semibold text-stone-600">Messages by</dt><dd>{{ $customer->notify_via->label() }}</dd>
            <dt class="text-sm font-semibold text-stone-600">Bookings</dt>
            <dd>
                @foreach (BookingStatus::cases() as $status)
                    <span class="mr-3 whitespace-nowrap">{{ ucfirst(str_replace('_', '-', $status->value)) }} <strong class="tabular-nums">{{ $counts[$status->value] ?? 0 }}</strong></span>
                @endforeach
            </dd>
        </dl>

        <section class="card" aria-labelledby="account-heading">
            <h2 id="account-heading" class="mb-2 font-semibold">Account</h2>
            @if ($customer->is_active)
                <p class="muted mb-4">Deactivating ends their sessions and stops log-in and booking. Their history stays. Cancel any upcoming bookings first.</p>
                <form method="POST" action="{{ route('admin.customers.active', $customer) }}" data-confirm="Deactivate {{ $customer->name }}'s account?">
                    @csrf @method('PUT')
                    <input type="hidden" name="active" value="0">
                    <button type="submit" class="btn btn-danger w-full">Deactivate account</button>
                </form>
            @elseif ($customer->anonymised_at)
                <p class="muted">Deleted accounts cannot be reactivated.</p>
            @else
                <p class="muted mb-4">This account is deactivated: the customer cannot log in or book.</p>
                <form method="POST" action="{{ route('admin.customers.active', $customer) }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="active" value="1">
                    <button type="submit" class="btn btn-primary w-full">Reactivate account</button>
                </form>
            @endif
            @unless ($customer->anonymised_at)
                <form method="POST" action="{{ route('admin.customers.destroy', $customer) }}" class="mt-6 space-y-3 border-t border-stone-200 pt-5" novalidate>
                    @csrf @method('DELETE')
                    <h3 class="font-semibold">Delete account on request</h3>
                    <p class="muted">For a customer who asks to be forgotten (GDPR). Removes name, email, phone, notes and rating comments. Cannot be undone.</p>
                    <x-field name="confirm" label="Type DELETE to confirm" autocomplete="off" />
                    <button type="submit" class="btn btn-danger w-full">Delete account</button>
                </form>
            @endunless
        </section>
    </div>

    <h2 class="mb-3 text-xl font-semibold">Booking history</h2>
    @if ($bookings->isEmpty())
        <p class="card muted">No bookings yet.</p>
    @else
        <div class="table-wrap" tabindex="0">
            <table class="data-table">
                <caption class="sr-only">Bookings of {{ $customer->name }}, newest first</caption>
                <thead><tr><th scope="col">#</th><th scope="col">When</th><th scope="col">Service</th><th scope="col">Employee</th><th scope="col">Status</th><th scope="col">Rating</th></tr></thead>
                <tbody>
                    @foreach ($bookings as $booking)
                        <tr>
                            <td><a href="{{ route('bookings.show', $booking) }}" class="link">{{ $booking->id }}<span class="sr-only">: open booking</span></a></td>
                            <td class="whitespace-nowrap">{{ Format::local($booking->starts_at_utc) }}</td>
                            <td>{{ $booking->service_name_snapshot }}</td>
                            <td>{{ $booking->employee->name }}</td>
                            <td><x-status :status="$booking->status" /></td>
                            <td class="whitespace-nowrap">{{ $booking->rating ? $booking->rating->stars.'/5' : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $bookings->links() }}</div>
    @endif
</x-layout>
