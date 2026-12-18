@use('App\Support\Format')
<x-layout title="Audit log">
    <h1 class="page-title">Audit log</h1>

    <div class="table-wrap" tabindex="0">
        <table class="data-table">
            <thead><tr><th scope="col">When (Riga)</th><th scope="col">Actor</th><th scope="col">Action</th><th scope="col">Subject</th><th scope="col">Details</th></tr></thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td class="whitespace-nowrap">{{ Format::local($log->occurred_at_utc, 'd.m.Y H:i:s') }}</td>
                        <td>{{ $log->actor?->name ?? 'system' }}</td>
                        <td class="font-mono text-xs">{{ $log->action }}</td>
                        <td>{{ $log->subject_type }} #{{ $log->subject_id }}</td>
                        <td class="font-mono text-xs break-all">{{ $log->metadata ? json_encode($log->metadata, JSON_UNESCAPED_SLASHES) : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">Nothing logged yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>
</x-layout>
