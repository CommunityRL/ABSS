<x-layout title="Employees">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="page-title mb-0">Employees</h1>
        <a href="{{ route('admin.employees.create') }}" class="btn btn-primary">New employee</a>
    </div>

    <div class="table-wrap" tabindex="0">
        <table class="data-table">
            <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Services</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($employees as $employee)
                    <tr>
                        <td>{{ $employee->name }}</td>
                        <td>{{ $employee->email }}</td>
                        <td>{{ $employee->services->pluck('name')->join(', ') ?: '—' }}</td>
                        <td>{{ $employee->is_active ? 'Active' : 'Inactive' }}</td>
                        <td class="whitespace-nowrap">
                            <a href="{{ route('admin.employees.edit', $employee) }}" class="link">Edit<span class="sr-only"> {{ $employee->name }}</span></a>
                            <a href="{{ route('admin.employees.schedule', $employee) }}" class="link ml-3">Schedule<span class="sr-only"> of {{ $employee->name }}</span></a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">No employees yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layout>
