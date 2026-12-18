@use('App\Support\Format')
<x-layout :title="'Schedule of '.$employee->name">
    <a href="{{ route('admin.employees.index') }}" class="back-link">All employees</a>
    <h1 class="page-title">Schedule of {{ $employee->name }}</h1>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card" aria-labelledby="weekly-heading">
            <h2 id="weekly-heading" class="mb-3 text-lg font-semibold">Weekly working hours</h2>

            @if ($weekly->isEmpty())
                <p class="muted mb-4">No working hours yet, so no slots can be booked.</p>
            @else
                <ul class="mb-4 divide-y divide-stone-100">
                    @foreach ($weekly as $block)
                        <li class="py-2">
                            {{-- Edit times in place; the weekday of an existing interval is fixed. --}}
                            <form method="POST" action="{{ route('admin.weekly.update', $block) }}" class="flex flex-wrap items-center gap-2">
                                @csrf @method('PUT')
                                <span class="w-24 font-medium">{{ Format::weekday($block->weekday) }}</span>
                                <label class="sr-only" for="start-{{ $block->id }}">Start on {{ Format::weekday($block->weekday) }}</label>
                                <input id="start-{{ $block->id }}" name="start_time" type="time" step="900" value="{{ Format::time($block->start_time) }}" class="input w-auto">
                                <span aria-hidden="true">–</span>
                                <label class="sr-only" for="end-{{ $block->id }}">End on {{ Format::weekday($block->weekday) }}</label>
                                <input id="end-{{ $block->id }}" name="end_time" type="time" step="900" value="{{ Format::time($block->end_time) }}" class="input w-auto">
                                <button type="submit" class="btn btn-secondary btn-sm">Save</button>
                            </form>
                            <form method="POST" action="{{ route('admin.weekly.destroy', $block) }}" class="mt-1">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-sm text-red-700 underline">Remove<span class="sr-only"> {{ Format::weekday($block->weekday) }} {{ Format::time($block->start_time) }}</span></button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
            <form method="POST" action="{{ route('admin.weekly.store', $employee) }}" class="grid gap-3 sm:grid-cols-3">
                @csrf
                <h3 class="font-medium sm:col-span-3">Add working interval</h3>
                <div>
                    <label for="weekday" class="label">Day</label>
                    <select id="weekday" name="weekday" class="input" required>
                        @foreach (range(1, 7) as $day)
                            <option value="{{ $day }}" @selected((int) old('weekday') === $day)>{{ Format::weekday($day) }}</option>
                        @endforeach
                    </select>
                </div>
                <x-field name="start_time" label="From" type="time" step="900" min="06:00" max="22:00" value="09:00" required />
                <x-field name="end_time" label="Until" type="time" step="900" min="06:00" max="22:00" value="17:00" required />
                <p class="muted sm:col-span-3">Between 06:00 and 22:00 on quarter hours. Intervals on the same day may not overlap.</p>
                <div class="sm:col-span-3"><button type="submit" class="btn btn-primary">Add interval</button></div>
            </form>
        </section>

        @include('schedule._exceptions', ['storeAction' => route('admin.exceptions.store', $employee)])
    </div>
</x-layout>
