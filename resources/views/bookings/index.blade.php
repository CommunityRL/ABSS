@use('App\Support\Format')
<x-layout title="My bookings">
    <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
        <h1 class="page-title mb-0">My bookings</h1>
        <a href="{{ route('home') }}" class="btn btn-primary">Book an appointment</a>
    </div>

    @foreach (['Upcoming' => $upcoming, 'Past' => $past] as $heading => $list)
        <section class="mb-10" aria-labelledby="{{ Str::slug($heading) }}">
            <h2 id="{{ Str::slug($heading) }}" class="mb-3 text-xl font-semibold">{{ $heading }}</h2>
            @if ($list->isEmpty())
                <p class="card muted">{{ $heading === 'Upcoming' ? 'Nothing booked yet. Your next appointment will appear here.' : 'No past bookings.' }}</p>
            @else
                <ul class="menu">
                    @foreach ($list as $booking)
                        <li class="flex items-center gap-4">
                            <x-date-tile :at="$booking->starts_at_utc" :muted="$heading === 'Past'" />
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-stone-900">{{ $booking->service_name_snapshot }}</p>
                                <p class="text-sm text-stone-600">{{ Format::local($booking->starts_at_utc) }} with {{ $booking->employee->name }}</p>
                                <x-status :status="$booking->status" class="mt-1 sm:hidden" />
                            </div>
                            <span class="hidden sm:block"><x-status :status="$booking->status" /></span>
                            @if ($booking->status === \App\Enums\BookingStatus::Completed && ! $booking->rating)
                                <a href="{{ route('bookings.show', $booking) }}#rate" class="btn btn-primary btn-sm">Rate<span class="sr-only"> {{ $booking->employee->name }} for booking #{{ $booking->id }}</span></a>
                            @endif
                            <a href="{{ route('bookings.show', $booking) }}" class="btn btn-secondary btn-sm">Details<span class="sr-only"> of booking #{{ $booking->id }}</span></a>
                        </li>
                    @endforeach
                </ul>
                @if ($heading === 'Past')<div class="mt-4">{{ $list->links() }}</div>@endif
            @endif
        </section>
    @endforeach
</x-layout>
