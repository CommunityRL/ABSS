<x-layout title="Choose a new password">
    <div class="card mx-auto max-w-md sm:p-8">
        <h1 class="mb-2 text-3xl font-bold">Choose a new password</h1>
        <p class="mb-6 text-stone-600">At least 8 characters.</p>
        <form method="POST" action="{{ route('password.update') }}" class="space-y-4" novalidate>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <x-field name="email" label="Email" type="email" :value="$email" autocomplete="email" required />
            <x-field name="password" label="New password" type="password" autocomplete="new-password" required autofocus />
            <x-field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
            <button type="submit" class="btn btn-primary w-full">Reset password</button>
        </form>
    </div>
</x-layout>
