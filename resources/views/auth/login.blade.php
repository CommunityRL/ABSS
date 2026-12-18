<x-layout title="Log in">
    <div class="card mx-auto max-w-md sm:p-8">
        <h1 class="mb-2 text-3xl font-bold">Log in</h1>
        <p class="mb-6 text-stone-600">Welcome back. Log in to book or manage your appointments.</p>
        <form method="POST" action="{{ route('login') }}" class="space-y-4" novalidate>
            @csrf
            <x-field name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <x-field name="password" label="Password" type="password" autocomplete="current-password" required />
            <p class="-mt-2 text-right text-sm"><a href="{{ route('password.request') }}" class="link">Forgot password?</a></p>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="remember" value="1" class="size-4 accent-teal-700"> Remember me
            </label>
            <button type="submit" class="btn btn-primary w-full">Log in</button>
        </form>
        <p class="mt-6 border-t border-stone-200 pt-5 text-center text-sm text-stone-600">No account? <a href="{{ route('register') }}" class="link">Register</a></p>
    </div>
</x-layout>
