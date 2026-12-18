<?php

use App\Http\Requests\ServiceRequest;
use Illuminate\Support\Facades\Validator;

function durationPasses(int $minutes): bool
{
    $rules = (new ServiceRequest)->rules();

    return Validator::make(['duration_minutes' => $minutes], ['duration_minutes' => $rules['duration_minutes']])->passes();
}

test('TC-U02 durations of 15 and 240 minutes are accepted', function () {
    expect(durationPasses(15))->toBeTrue()->and(durationPasses(240))->toBeTrue();
});

test('TC-U03 durations of 14, 16 and 241 minutes are rejected', function (int $minutes) {
    expect(durationPasses($minutes))->toBeFalse();
})->with([14, 16, 241]);
