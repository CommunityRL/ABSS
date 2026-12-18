<x-layout title="Forgot password">
    <div class="card mx-auto max-w-md sm:p-8">
        <h1 class="mb-2 text-3xl font-bold">Forgot your password?</h1>
        <p class="mb-6 text-stone-600">Enter your account's email and we will send you a link to choose a new password.</p>
        <form method="POST" action="{{ route('password.email') }}" class="space-y-4" novalidate>
            @csrf
            <x-field name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <button type="submit" class="btn btn-primary w-full">Send reset link</button>
        </form>
        <p class="mt-6 border-t border-stone-200 pt-5 text-center text-sm text-stone-600"><a href="{{ route('login') }}" class="link">Back to log in</a></p>
    </div>
</x-layout>
