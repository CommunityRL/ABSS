<x-layout title="Profile">
    <h1 class="page-title">Your profile</h1>

    <div class="grid gap-6 md:grid-cols-2">
        <form method="POST" action="{{ route('profile.update') }}" class="card space-y-4">
            @csrf @method('PUT')
            <h2 class="text-lg font-semibold">Details</h2>
            <div>
                <span class="label">Email</span>
                <p>{{ $user->email }}</p>
            </div>
            <x-field name="name" label="Name" :value="$user->name" autocomplete="name" required />
            <button type="submit" class="btn btn-primary">Save name</button>
        </form>

        <form method="POST" action="{{ route('profile.password') }}" class="card space-y-4">
            @csrf @method('PUT')
            <h2 class="text-lg font-semibold">Change password</h2>
            <x-field name="current_password" label="Current password" type="password" autocomplete="current-password" required />
            <x-field name="password" label="New password" type="password" autocomplete="new-password" required />
            <x-field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
            <button type="submit" class="btn btn-primary">Change password</button>
        </form>

        <form method="POST" action="{{ route('profile.notifications') }}" class="card space-y-4 md:col-span-2 md:max-w-xl">
            @csrf @method('PUT')
            <h2 class="text-lg font-semibold">Notifications</h2>
            <p class="muted">We confirm each booking and remind you {{ config('booking.reminder_hours') }} hours before it starts.</p>
            @include('profile._contact-fields', ['user' => $user])
            <button type="submit" class="btn btn-primary">Save notification settings</button>
        </form>

        @if ($user->hasRole(\App\Enums\Role::Customer))
            <section class="card md:col-span-2 md:max-w-xl" aria-labelledby="your-data-heading">
                <h2 id="your-data-heading" class="mb-1 text-lg font-semibold">Your data</h2>
                <p class="muted mb-4">Download everything we store about you: your details, bookings and ratings.</p>
                <a href="{{ route('profile.export') }}" class="btn btn-secondary" download>Download my data</a>
            </section>
            <form method="POST" action="{{ route('profile.destroy') }}" class="card space-y-4 border-red-200 md:col-span-2 md:max-w-xl" data-confirm="Delete your account? This cannot be undone." novalidate>
                @csrf @method('DELETE')
                <h2 class="text-lg font-semibold">Delete account</h2>
                <p class="text-stone-700">Your name, email, phone number, notes and rating comments are removed and you can no longer log in. Past bookings stay in the business's records without your details. Cancel any upcoming bookings first.</p>
                <x-field name="delete_password" label="Your password, to confirm" type="password" autocomplete="current-password" bag="deleteAccount" required />
                <button type="submit" class="btn btn-danger">Delete my account</button>
            </form>
        @endif
    </div>
</x-layout>
