{{-- Shared body of the 403/404/419 pages: says what happened and offers a way back. --}}
<x-layout :title="$title">
    <div class="mx-auto max-w-lg py-8 text-center">
        <p class="font-display text-6xl font-bold text-teal-700">{{ $code }}</p>
        <h1 class="mt-4 text-2xl font-bold">{{ $title }}</h1>
        <p class="mt-2 text-stone-600">{{ $text }}</p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            @auth
                <a href="{{ route(auth()->user()->role->homeRoute()) }}" class="btn btn-primary">Go to your start page</a>
            @else
                <a href="{{ route('home') }}" class="btn btn-primary">See services</a>
                <a href="{{ route('login') }}" class="btn btn-secondary">Log in</a>
            @endauth
        </div>
    </div>
</x-layout>
