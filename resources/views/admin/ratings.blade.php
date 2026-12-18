@use('App\Support\Format')
@use('App\Models\Rating')
<x-layout title="Ratings">
    <h1 class="page-title">Ratings</h1>

    <h2 class="mb-3 text-xl font-semibold">By employee</h2>
    <ul class="menu mb-10 max-w-2xl">
        @foreach ($employees as $employee)
            <li class="flex items-center justify-between gap-4">
                <span class="font-semibold">{{ $employee->name }}@unless ($employee->is_active)<span class="chip ml-2">Inactive</span>@endunless</span>
                <x-stars :average="$employee->ratings_received_avg_stars" :count="$employee->ratings_received_count" />
            </li>
        @endforeach
    </ul>

    <h2 class="mb-3 text-xl font-semibold">All ratings</h2>
    <div class="table-wrap" tabindex="0">
        <table class="data-table">
            <thead><tr><th scope="col">Given (Riga)</th><th scope="col">Employee</th><th scope="col">Stars</th><th scope="col">Comment</th><th scope="col">Booking</th></tr></thead>
            <tbody>
                @forelse ($ratings as $rating)
                    <tr>
                        <td class="whitespace-nowrap">{{ Format::local($rating->created_at, 'd.m.Y H:i') }}</td>
                        <td>{{ $rating->employee->name }}</td>
                        <td class="whitespace-nowrap">{{ $rating->stars }}/5 <span class="text-stone-600">{{ Rating::label($rating->stars) }}</span></td>
                        <td class="whitespace-pre-line">{{ $rating->comment }}</td>
                        <td><a href="{{ route('bookings.show', $rating->booking) }}" class="link">#{{ $rating->booking_id }}</a><span class="block text-stone-600">{{ $rating->customer->name }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">No ratings yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $ratings->links() }}</div>
</x-layout>
