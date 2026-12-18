@use('App\Support\Format')
<x-layout title="Administrators">
    <h1 class="page-title">Administrators</h1>

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <ul class="menu self-start">
            @foreach ($admins as $admin)
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">{{ $admin->name }}@if ($admin->is(auth()->user()))<span class="text-stone-600 font-normal"> (you)</span>@endif</p>
                        <p class="break-all text-sm text-stone-600">{{ $admin->email }} · since {{ Format::local($admin->created_at, 'd.m.Y') }}</p>
                    </div>
                    @if ($admin->is_active)<span class="chip bg-teal-50 text-teal-800">Active</span>@else<span class="chip">Deactivated</span>@endif
                    @unless ($admin->is(auth()->user()))
                        <form method="POST" action="{{ route('admin.admins.active', $admin) }}" @if ($admin->is_active) data-confirm="Deactivate {{ $admin->name }}? They will no longer be able to log in." @endif>
                            @csrf @method('PUT')
                            <input type="hidden" name="active" value="{{ $admin->is_active ? 0 : 1 }}">
                            <button type="submit" @class(['btn btn-sm', 'btn-danger' => $admin->is_active, 'btn-secondary' => ! $admin->is_active])>{{ $admin->is_active ? 'Deactivate' : 'Reactivate' }}<span class="sr-only"> {{ $admin->name }}</span></button>
                        </form>
                    @endunless
                </li>
            @endforeach
        </ul>

        <section class="card self-start" aria-labelledby="add-admin-heading">
            <h2 id="add-admin-heading" class="mb-1 text-lg font-semibold">Add an administrator</h2>
            <p class="muted mb-4">Administrators can see and change everything, including customer details. They get an email to set their own password.</p>
            <form method="POST" action="{{ route('admin.admins.store') }}" class="space-y-4" novalidate>
                @csrf
                <x-field name="name" label="Name" autocomplete="off" required />
                <x-field name="email" label="Email" type="email" autocomplete="off" required />
                <button type="submit" class="btn btn-primary w-full">Add administrator</button>
            </form>
        </section>
    </div>
</x-layout>
