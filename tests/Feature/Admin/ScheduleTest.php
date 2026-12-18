<?php

use App\Models\AuditLog;
use App\Models\AvailabilityException;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Models\WeeklyAvailability;

beforeEach(function () {
    freezeTime();
    $this->admin = User::factory()->admin()->create();
    $this->service = Service::factory()->create(['duration_minutes' => 30]);
    $this->employee = employeeFor($this->service, [[1, '09:00', '12:00']]);
    $this->block = $this->employee->weeklyAvailabilities()->sole();
});

function addWeekly(User $as, User $employee, int $weekday, string $start, string $end)
{
    return test()->actingAs($as)->post(route('admin.weekly.store', $employee), compact('weekday') + ['start_time' => $start, 'end_time' => $end]);
}

function addException(User $as, string $url, string $date, string $start, string $end)
{
    return test()->actingAs($as)->post($url, ['exception_date' => $date, 'start_time' => $start, 'end_time' => $end]);
}

test('FR-08 admin adds an adjacent interval on the same day', function () {
    addWeekly($this->admin, $this->employee, 1, '12:00', '15:00')->assertSessionHas('status');

    expect($this->employee->weeklyAvailabilities()->count())->toBe(2)
        ->and(AuditLog::where('action', 'AVAILABILITY_CREATED')->exists())->toBeTrue();
});

test('TC-U16 an overlapping weekly interval is rejected', function () {
    addWeekly($this->admin, $this->employee, 1, '11:00', '14:00')
        ->assertSessionHas('error', 'This interval overlaps another working interval on the same day.');

    expect($this->employee->weeklyAvailabilities()->count())->toBe(1);
});

test('BR-12 intervals outside 06:00-22:00, off quarter hours or reversed are rejected', function (string $start, string $end, string $field) {
    addWeekly($this->admin, $this->employee, 2, $start, $end)->assertSessionHasErrors($field);
})->with([
    'too early' => ['05:45', '09:00', 'start_time'],
    'too late' => ['20:00', '22:15', 'end_time'],
    'off grid' => ['09:10', '12:00', 'start_time'],
    'reversed' => ['12:00', '09:00', 'end_time'],
]);

test('TC-I14 shortening an interval through a future booking is rejected and nothing changes', function () {
    $booking = Booking::factory()->at(riga(NEXT_MONDAY.' 11:00'))->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id]);

    $this->actingAs($this->admin)->put(route('admin.weekly.update', $this->block), ['start_time' => '09:00', 'end_time' => '11:00'])
        ->assertSessionHas('error', fn ($message) => str_contains($message, "Booking #{$booking->id}"));

    expect($this->block->fresh()->end_time)->toBe('12:00:00');
});

test('FR-22 shortening that keeps every booking inside is allowed', function () {
    Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id]);

    $this->actingAs($this->admin)->put(route('admin.weekly.update', $this->block), ['start_time' => '09:30', 'end_time' => '10:30'])
        ->assertSessionHas('status');

    expect($this->block->fresh()->end_time)->toBe('10:30:00');
});

test('FR-22 deleting an interval that holds a future booking is rejected', function () {
    Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id]);

    $this->actingAs($this->admin)->delete(route('admin.weekly.destroy', $this->block))->assertSessionHas('error');
    expect(WeeklyAvailability::whereKey($this->block->id)->exists())->toBeTrue();
});

test('past and cancelled bookings do not block schedule changes', function () {
    Booking::factory()->at(riga('2026-12-28 10:00'))->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id]);

    $this->actingAs($this->admin)->delete(route('admin.weekly.destroy', $this->block))->assertSessionHas('status');
    expect(WeeklyAvailability::count())->toBe(0);
});

test('TC-I04 an employee adds an exception to own schedule; it removes slots', function () {
    addException($this->employee, route('employee.exceptions.store'), NEXT_MONDAY, '09:00', '10:00')->assertSessionHas('status');

    $exception = AvailabilityException::sole();
    expect($exception->employee_id)->toBe($this->employee->id);

    $this->actingAs(User::factory()->create())
        ->get(route('availability', ['service' => $this->service->id, 'employee' => $this->employee->id, 'date' => NEXT_MONDAY]))
        ->assertDontSee('value="'.riga(NEXT_MONDAY.' 09:30')->format('Y-m-d H:i:s').'"', false)
        ->assertSee('value="'.riga(NEXT_MONDAY.' 10:00')->format('Y-m-d H:i:s').'"', false);
});

test('TC-I04 an employee cannot delete another employee\'s exception or edit weekly hours', function () {
    $colleague = employeeFor($this->service);
    $theirs = $colleague->availabilityExceptions()->create(['exception_date' => NEXT_MONDAY, 'start_time' => '09:00', 'end_time' => '10:00']);

    $this->actingAs($this->employee)->delete(route('exceptions.destroy', $theirs))->assertForbidden();
    addWeekly($this->employee, $this->employee, 2, '09:00', '12:00')->assertForbidden();

    expect(AvailabilityException::whereKey($theirs->id)->exists())->toBeTrue();
});

test('an employee deletes own exception; an admin deletes anyone\'s', function () {
    $own = $this->employee->availabilityExceptions()->create(['exception_date' => NEXT_MONDAY, 'start_time' => '09:00', 'end_time' => '10:00']);
    $other = $this->employee->availabilityExceptions()->create(['exception_date' => NEXT_MONDAY, 'start_time' => '11:00', 'end_time' => '12:00']);

    $this->actingAs($this->employee)->delete(route('exceptions.destroy', $own))->assertSessionHas('status');
    $this->actingAs($this->admin)->delete(route('exceptions.destroy', $other))->assertSessionHas('status');

    expect(AvailabilityException::count())->toBe(0);
});

test('TC-I15 an exception intersecting a future confirmed booking is rejected and not stored', function () {
    $booking = Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id]);

    addException($this->admin, route('admin.exceptions.store', $this->employee), NEXT_MONDAY, '10:15', '11:00')
        ->assertSessionHas('error', fn ($message) => str_contains($message, "Booking #{$booking->id}"));

    expect(AvailabilityException::count())->toBe(0);
});

test('an exception touching a booking boundary is allowed (half-open)', function () {
    Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id]);

    addException($this->employee, route('employee.exceptions.store'), NEXT_MONDAY, '10:30', '12:00')->assertSessionHas('status');
});

test('exception validation errors use their own bag, so they show only under the exception form', function () {
    addException($this->admin, route('admin.exceptions.store', $this->employee), NEXT_MONDAY, '05:00', '10:00')
        ->assertSessionHasErrorsIn('exception', 'start_time');

    $this->actingAs($this->admin)
        ->from(route('admin.employees.schedule', $this->employee))
        ->followingRedirects()
        ->post(route('admin.exceptions.store', $this->employee), ['exception_date' => NEXT_MONDAY, 'start_time' => '05:00', 'end_time' => '10:00'])
        ->assertSee('id="exception-start_time-error"', false)
        ->assertDontSee('id="start_time-error"', false);
});

test('an exception for a past date is rejected', function () {
    addException($this->employee, route('employee.exceptions.store'), '2026-12-31', '09:00', '10:00')->assertSessionHas('error');
});

test('schedule pages render', function () {
    $this->actingAs($this->admin)->get(route('admin.employees.schedule', $this->employee))->assertOk()->assertSee('Monday');
    $this->actingAs($this->employee)->get(route('employee.schedule'))->assertOk()->assertSee('09:00–12:00');
});
