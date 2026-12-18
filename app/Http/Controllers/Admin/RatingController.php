<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Rating;
use App\Models\User;
use Illuminate\View\View;

/** CR-10 (proposed): averages per employee and every rating with its comment. Comments are visible to staff only. */
class RatingController extends Controller
{
    public function index(): View
    {
        return view('admin.ratings', [
            'employees' => User::where('role', Role::Employee)
                ->withCount('ratingsReceived')->withAvg('ratingsReceived', 'stars')
                ->orderByDesc('ratings_received_avg_stars')->orderBy('name')
                ->get(),
            'ratings' => Rating::with(['customer', 'employee', 'booking'])->latest('id')->paginate(25),
        ]);
    }
}
