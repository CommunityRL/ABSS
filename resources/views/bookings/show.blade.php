@use('App\Support\Format')
@use('App\Enums\BookingStatus')
<x-layout :title="'Booking #'.$booking->id">
    <div class="mb-6 flex items-center gap-4">
        <x-date-tile :at="$booking->starts_at_utc" :muted="$booking->status !== BookingStatus::Confirmed" />
        <div>
            <h1 class="page-title mb-1">{{ $booking->service_name_snapshot }}</h1>
            <p class="text-stone-600">Booking #{{ $booking->id }}</p>
        </div>
    </div>

    <dl class="card grid gap-x-8 gap-y-4 sm:grid-cols-[max-content_1fr]">
        <dt class="text-sm font-semibold text-stone-600">Status</dt><dd><x-status :status="$booking->status" /></dd>
        <dt class="text-sm font-semibold text-stone-600">When</dt>
        <dd class="font-semibold">{{ Format::local($booking->starts_at_utc) }}–{{ Format::local($booking->ends_at_utc, 'H:i') }} <span class="font-normal text-stone-600">(Riga time)</span></dd>
        <dt class="text-sm font-semibold text-stone-600">Service</dt>
        <dd><x-service-facts :minutes="$booking->duration_minutes_snapshot" :cents="$booking->price_cents_snapshot" /></dd>
        <dt class="text-sm font-semibold text-stone-600">Employee</dt><dd>{{ $booking->employee->name }}</dd>
        <dt class="text-sm font-semibold text-stone-600">Customer</dt><dd>{{ $booking->customer->name }}</dd>
        @if ($booking->customer_note)
            <dt class="text-sm font-semibold text-stone-600">Note</dt><dd class="whitespace-pre-line">{{ $booking->customer_note }}</dd>
        @endif
        @if ($booking->cancelled_at_utc)
            <dt class="text-sm font-semibold text-stone-600">Cancelled</dt><dd>{{ Format::local($booking->cancelled_at_utc) }}</dd>
        @endif
    </dl>

    @php($customerLocked = ! auth()->user()->hasRole(\App\Enums\Role::Admin) && $booking->customerDeadlinePassed())
    @if ($booking->status === BookingStatus::Confirmed)
        <div class="mt-6 flex flex-wrap gap-3">
            @if ($booking->starts_at_utc->isFuture())
                <a href="{{ route('bookings.calendar', $booking) }}" class="btn btn-secondary" download>Add to calendar</a>
            @endif
            @if (! $customerLocked)
            @can('reschedule', $booking)
                <a href="{{ route('bookings.reschedule', $booking) }}" class="btn btn-secondary">Reschedule</a>
            @endcan
            @endif
            @can('cancel', $booking)
                @if (! $customerLocked)
                <form method="POST" action="{{ route('bookings.cancel', $booking) }}" data-confirm="Cancel booking #{{ $booking->id }}?">
                    @csrf
                    <button type="submit" class="btn btn-danger">Cancel booking</button>
                </form>
                @endif
            @endcan
            @can('recordOutcome', $booking)
                @php($isAdmin = auth()->user()->hasRole(\App\Enums\Role::Admin))
                @if ($isAdmin ? $booking->starts_at_utc->isPast() : $booking->ends_at_utc->isPast())
                    @foreach ([BookingStatus::Completed, BookingStatus::NoShow] as $outcome)
                        <form method="POST" action="{{ route($isAdmin ? 'admin.bookings.status' : 'employee.bookings.status', $booking) }}">
                            @csrf
                            <input type="hidden" name="status" value="{{ $outcome->value }}">
                            <button type="submit" class="btn btn-secondary">Mark {{ str_replace('_', '-', $outcome->value) }}</button>
                        </form>
                    @endforeach
                @endif
            @endcan
        </div>
        @if (auth()->user()->hasRole(\App\Enums\Role::Customer))
            @if ($customerLocked)
                <p class="muted mt-3">This booking starts in less than {{ config('booking.change_deadline_hours') }} hours, so it can no longer be changed online.</p>
            @else
                <p class="muted mt-3">Changes are possible until {{ Format::local($booking->starts_at_utc->subHours(config('booking.change_deadline_hours'))) }}.</p>
            @endif
        @endif
    @endif

    @if ($booking->rating)
        <section class="card mt-6" aria-labelledby="rating-heading">
            <h2 id="rating-heading" class="mb-2 text-lg font-semibold">{{ auth()->id() === $booking->customer_id ? 'Your rating' : 'Customer rating' }}</h2>
            <p><span class="star text-xl" aria-hidden="true">{{ str_repeat('★', $booking->rating->stars) }}</span><span class="text-xl text-stone-500" aria-hidden="true">{{ str_repeat('☆', 5 - $booking->rating->stars) }}</span>
                <span class="ml-1 font-semibold">{{ $booking->rating->stars }}/5, {{ \App\Models\Rating::label($booking->rating->stars) }}</span></p>
            @if ($booking->rating->comment)
                <p class="mt-2 whitespace-pre-line text-stone-700">{{ $booking->rating->comment }}</p>
            @endif
        </section>
    @elseif ($booking->status === BookingStatus::Completed)
        @can('rate', $booking)
            <section id="rate" class="card mt-6 scroll-mt-6" aria-labelledby="rate-heading">
                <h2 id="rate-heading" class="mb-1 text-lg font-semibold">How was your visit with {{ $booking->employee->name }}?</h2>
                <p class="muted mb-4">Your stars count towards {{ $booking->employee->name }}'s public rating. Only staff can read your comment.</p>
                <form method="POST" action="{{ route('bookings.rate', $booking) }}" class="space-y-4" novalidate>
                    @csrf
                    <fieldset @error('stars') aria-describedby="stars-error" @enderror>
                        <legend class="label">Rating</legend>
                        <div class="star-input">
                            @foreach (range(1, 5) as $n)
                                <label><input type="radio" name="stars" value="{{ $n }}" class="sr-only" @checked((int) old('stars') === $n) required><span class="sr-only">{{ $n }} {{ Str::plural('star', $n) }}, {{ \App\Models\Rating::label($n) }}</span></label>
                            @endforeach
                        </div>
                        <p class="mt-1 text-sm text-stone-600">1 is poor, 5 is excellent.</p>
                        @error('stars')<p id="stars-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </fieldset>
                    <div>
                        <label for="comment" class="label">Comment <span class="font-normal text-stone-600">(optional)</span></label>
                        <textarea id="comment" name="comment" rows="3" maxlength="500" class="input" @error('comment') aria-invalid="true" aria-describedby="comment-error" @enderror>{{ old('comment') }}</textarea>
                        @error('comment')<p id="comment-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </div>
                    <button type="submit" class="btn btn-primary">Send rating</button>
                </form>
            </section>
        @endcan
    @endif
</x-layout>
