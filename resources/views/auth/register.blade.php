<x-layout title="Register">
    <div class="card mx-auto max-w-md sm:p-8">
        <h1 class="mb-2 text-3xl font-bold">Create an account</h1>
        <p class="mb-6 text-stone-600">You need an account to book, so we can keep your appointments together.</p>
        <form method="POST" action="{{ route('register') }}" class="space-y-4" novalidate>
            @csrf
            <x-field name="name" label="Name" autocomplete="name" required />
            <x-field name="email" label="Email" type="email" autocomplete="email" required />
            <x-field name="password" label="Password" type="password" autocomplete="new-password" required />
            <x-field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
            @include('profile._contact-fields')
            <button type="submit" class="btn btn-primary w-full">Create account</button>
        </form>
        <p class="mt-6 border-t border-stone-200 pt-5 text-center text-sm text-stone-600">Already registered? <a href="{{ route('login') }}" class="link">Log in</a></p>
    </div>
</x-layout>
