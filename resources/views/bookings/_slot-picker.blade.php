{{--
    Slot radio list shared by booking and rescheduling. Each value is the UTC start;
    labels show Europe/Riga time (BR-14). Expects: $slots, $action, $submitLabel, and
    optional $hidden (extra fields) and $withNote (show the customer note box). Any slot can be taken by someone else
    before submit; the server re-checks it (UC-01 A2).
--}}
@use('App\Support\Format')
@if (empty($slots))
    <div class="card text-center">
        <p class="font-semibold">No free times on this day.</p>
        <p class="muted mt-1">Pick another day above{{ isset($employees) ? ', or choose someone else' : '' }}.</p>
    </div>
@else
    @php
        $groups = collect($slots)->groupBy(fn ($slot) => match (true) {
            (int) Format::local($slot, 'G') < 12 => 'Morning',
            (int) Format::local($slot, 'G') < 17 => 'Afternoon',
            default => 'Evening',
        });
    @endphp
    <form method="POST" action="{{ $action }}" class="space-y-6">
        @csrf
        @foreach ($hidden ?? [] as $field => $value)
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endforeach
        <fieldset class="card">
            <legend class="sr-only">Available start times</legend>
            <div class="space-y-5">
                @foreach ($groups as $part => $partSlots)
                    <div>
                        <p class="mb-2 text-sm font-semibold text-stone-600" aria-hidden="true">{{ $part }}</p>
                        <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                            @foreach ($partSlots as $slot)
                                @php($value = $slot->utc()->format('Y-m-d H:i:s'))
                                <label class="cursor-pointer">
                                    <input type="radio" name="starts_at" value="{{ $value }}" class="peer sr-only" required @checked(old('starts_at') === $value)>
                                    <span class="block rounded-lg border border-stone-200 bg-white py-2.5 text-center text-sm font-semibold tabular-nums text-stone-800 transition-colors hover:border-teal-500 peer-checked:border-honey peer-checked:bg-honey peer-checked:text-stone-900 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-teal-700">
                                        {{ Format::local($slot, 'H:i') }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            @error('starts_at')<p class="mt-3 text-sm text-red-700">{{ $message }}</p>@enderror
        </fieldset>
        @if (! empty($withNote))
            @include('bookings._note')
        @endif
        <button type="submit" class="btn btn-primary w-full sm:w-auto">{{ $submitLabel }}</button>
    </form>
@endif
