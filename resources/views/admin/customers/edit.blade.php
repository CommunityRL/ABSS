<x-layout :title="'Edit '.$customer->name">
    <a href="{{ route('admin.customers.show', $customer) }}" class="back-link">{{ $customer->name }}</a>
    <h1 class="page-title">Edit customer details</h1>

    <form method="POST" action="{{ route('admin.customers.update', $customer) }}" class="card max-w-xl space-y-4" novalidate>
        @csrf @method('PUT')
        <x-field name="name" label="Name" :value="$customer->name" autocomplete="off" required />
        <x-field name="email" label="Email" type="email" :value="$customer->email" autocomplete="off" required />
        @include('profile._contact-fields', ['user' => $customer])
        <p class="muted">The customer changes their own password. To help them, send a reset link from their page.</p>
        <div class="flex flex-wrap gap-3">
            <button type="submit" class="btn btn-primary">Save details</button>
            <a href="{{ route('admin.customers.show', $customer) }}" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</x-layout>
