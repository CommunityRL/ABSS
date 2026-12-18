@use('App\Support\Format')
<x-layout title="My schedule">
    <h1 class="page-title">My schedule</h1>

    <div class="grid gap-6 md:grid-cols-2">
        <section class="card" aria-labelledby="weekly-heading">
            <h2 id="weekly-heading" class="mb-3 text-lg font-semibold">Weekly working hours</h2>
            @if ($weekly->isEmpty())
                <p class="muted">No working hours set yet. An administrator sets these.</p>
            @else
                <ul class="divide-y divide-stone-100">
                    @foreach ($weekly as $block)
                        <li class="flex justify-between py-2">
                            <span>{{ Format::weekday($block->weekday) }}</span>
                            <span>{{ Format::time($block->start_time) }}–{{ Format::time($block->end_time) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @include('schedule._exceptions', ['storeAction' => route('employee.exceptions.store')])
    </div>
</x-layout>
