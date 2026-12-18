@php($editing = $service->exists)
<x-layout :title="$editing ? 'Edit service' : 'New service'">
    <a href="{{ route('admin.services.index') }}" class="back-link">All services</a>
    <h1 class="page-title">{{ $editing ? 'Edit '.$service->name : 'New service' }}</h1>

    <form method="POST" action="{{ $editing ? route('admin.services.update', $service) : route('admin.services.store') }}" class="card max-w-xl space-y-4">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-field name="name" label="Name" :value="$service->name" maxlength="120" required />
        <div>
            <label for="description" class="label">Description <span class="font-normal text-stone-600">(optional)</span></label>
            <textarea id="description" name="description" rows="3" class="input">{{ old('description', $service->description) }}</textarea>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="duration_minutes" label="Duration (minutes)" type="number" min="15" max="240" step="15"
                :value="$service->duration_minutes" aria-describedby="duration-help" required />
            <x-field name="price" label="Price (€)" inputmode="decimal"
                :value="$service->exists ? number_format($service->price_cents / 100, 2, '.', '') : null" required />
        </div>
        <p id="duration-help" class="muted -mt-2">15 to 240 minutes, in steps of 15.</p>

        <input type="hidden" name="is_active" value="0">
        <label class="flex items-center gap-2">
            <input type="checkbox" name="is_active" value="1" class="size-4 accent-teal-700" @checked(old('is_active', $service->is_active))>
            Active (customers can book it)
        </label>
        @if ($editing)
            <p class="muted">Changing the price or duration does not affect existing bookings.</p>
        @endif

        <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Create service' }}</button>
    </form>
</x-layout>
