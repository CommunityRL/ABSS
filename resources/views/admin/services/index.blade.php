@use('App\Support\Format')
<x-layout title="Services">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="page-title mb-0">Services</h1>
        <a href="{{ route('admin.services.create') }}" class="btn btn-primary">New service</a>
    </div>

    <div class="table-wrap" tabindex="0">
        <table class="data-table">
            <thead><tr><th scope="col">Name</th><th scope="col">Duration</th><th scope="col">Price</th><th scope="col">Employees</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($services as $service)
                    <tr>
                        <td>{{ $service->name }}</td>
                        <td>{{ $service->duration_minutes }} min</td>
                        <td class="whitespace-nowrap">{{ Format::money($service->price_cents) }}</td>
                        <td>{{ $service->employees_count }}</td>
                        <td>{{ $service->is_active ? 'Active' : 'Inactive' }}</td>
                        <td><a href="{{ route('admin.services.edit', $service) }}" class="link">Edit<span class="sr-only"> {{ $service->name }}</span></a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">No services yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layout>
