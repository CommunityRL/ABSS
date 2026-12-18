<x-layout>
    <div class="mb-8 max-w-2xl sm:mb-10">
        <h1 class="font-display text-4xl font-bold tracking-tight text-stone-900 sm:text-5xl">Book an appointment</h1>
        <p class="mt-3 text-lg text-stone-600">Pick a service, choose who you would like to see, then take any free time in the next {{ config('booking.horizon_days') }} days.</p>
    </div>

    @if ($services->isEmpty())
        <p class="card muted">No services are open for booking right now. Please check back later.</p>
    @else
        <x-steps :current="1" />
        <ul class="menu">
            @foreach ($services as $service)
                <li class="grid gap-3 sm:grid-cols-[1fr_auto] sm:items-center sm:gap-8">
                    <div>
                        <h2 class="text-lg font-semibold text-stone-900">{{ $service->name }}</h2>
                        @if ($service->description)
                            <p class="mt-1 max-w-prose text-sm text-stone-600">{{ $service->description }}</p>
                        @endif
                    </div>
                    <div class="flex items-center justify-between gap-4 sm:justify-end">
                        <x-service-facts :minutes="$service->duration_minutes" :cents="$service->price_cents" />
                        <a href="{{ route('services.show', $service) }}" class="btn btn-primary btn-sm">
                            Choose<span class="sr-only"> {{ $service->name }}</span>
                        </a>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layout>
