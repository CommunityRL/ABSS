<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\RatingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** CR-10 (proposed): a customer rates the employee for an appointment they had. */
class RatingController extends Controller
{
    public function store(Request $request, Booking $booking, RatingService $ratings): RedirectResponse
    {
        $this->authorize('rate', $booking);
        $input = $request->validate([
            'stars' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ], ['stars.required' => 'Choose from 1 to 5 stars.']);

        $ratings->rate($request->user(), $booking, (int) $input['stars'], $input['comment'] ?? null);

        return redirect()->route('bookings.show', $booking)->with('status', 'Thank you! Your rating was saved.');
    }
}
