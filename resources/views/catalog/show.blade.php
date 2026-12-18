<x-layout :title="$service->name">
    <a href="{{ route('home') }}" class="back-link">All services</a>
    <x-steps :current="2" />

    <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
        <div class="max-w-2xl">
            <h1 class="page-title mb-2">{{ $service->name }}</h1>
            @if ($service->description)
                <p class="text-stone-600">{{ $service->description }}</p>
            @endif
        </div>
        <x-service-facts :minutes="$service->duration_minutes" :cents="$service->price_cents" />
    </div>

    <h2 class="mb-3 text-xl font-semibold">Who would you like to see?</h2>
    @if ($employees->isEmpty())
        <p class="card muted">Nobody offers this service at the moment. <a href="{{ route('home') }}" class="link">Choose another service</a></p>
    @else
        <ul class="menu">
            @foreach ($employees as $employee)
                <li class="flex items-center justify-between gap-4">
                    <span class="flex items-center gap-3">
                        <span class="grid size-10 place-items-center rounded-full bg-teal-100 font-display font-bold text-teal-800" aria-hidden="true">{{ mb_strtoupper(mb_substr($employee->name, 0, 1)) }}</span>
                        <span>
                            <span class="block font-semibold">{{ $employee->name }}</span>
                            <x-stars :average="$employee->ratings_received_avg_stars" :count="$employee->ratings_received_count" />
                        </span>
                    </span>
                    <a href="{{ route('availability', ['service' => $service->id, 'employee' => $employee->id]) }}" class="btn btn-primary btn-sm">
                        See times<span class="sr-only"> with {{ $employee->name }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-layout>
