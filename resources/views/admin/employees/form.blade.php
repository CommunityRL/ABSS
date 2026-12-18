@php($assigned = old('services', $employee?->services->pluck('id')->all() ?? []))
<x-layout :title="$employee ? 'Edit employee' : 'New employee'">
    <a href="{{ route('admin.employees.index') }}" class="back-link">All employees</a>
    <h1 class="page-title">{{ $employee ? 'Edit '.$employee->name : 'New employee' }}</h1>

    <form method="POST" action="{{ $employee ? route('admin.employees.update', $employee) : route('admin.employees.store') }}" class="card max-w-xl space-y-4">
        @csrf
        @if ($employee) @method('PUT') @endif

        <x-field name="name" label="Name" :value="$employee?->name" maxlength="120" required />
        <x-field name="email" label="Email" type="email" :value="$employee?->email" required />
        @unless ($employee)
            <x-field name="password" label="Initial password" type="password" autocomplete="new-password" required />
            <x-field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
            <p class="muted">Give this to the employee; they can change it on their profile page.</p>
        @endunless

        <fieldset>
            <legend class="label">Services this employee performs</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($services as $service)
                    <label class="flex items-center gap-2 {{ $service->is_active ? '' : 'text-stone-500' }}">
                        <input type="checkbox" name="services[]" value="{{ $service->id }}" class="size-4 accent-teal-700"
                            @checked(in_array($service->id, $assigned)) @disabled(! $service->is_active)>
                        {{ $service->name }} @unless ($service->is_active) (inactive) @endunless
                    </label>
                @endforeach
            </div>
            @error('services.*')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </fieldset>

        @if ($employee)
            <input type="hidden" name="is_active" value="0">
            <label class="flex items-center gap-2">
                <input type="checkbox" name="is_active" value="1" class="size-4 accent-teal-700" @checked(old('is_active', $employee->is_active))>
                Active (can log in and receive bookings)
            </label>
            <p class="muted">Deactivation is refused while the employee has upcoming confirmed bookings.</p>
        @endif

        <button type="submit" class="btn btn-primary">{{ $employee ? 'Save changes' : 'Create employee' }}</button>
    </form>
</x-layout>
