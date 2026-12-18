<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;

/* CR-09 (proposed): "Add to calendar" downloads the booking as an iCalendar file. */

beforeEach(function () {
    freezeTime();
    $this->service = Service::factory()->create(['name' => 'Colour, cut; and wash with a very long name that needs folding']);
    $this->customer = User::factory()->create();
    $this->booking = Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create([
        'customer_id' => $this->customer->id, 'service_id' => $this->service->id,
        'service_name_snapshot' => $this->service->name,
    ]);
});

test('the owner downloads a valid iCalendar event in UTC', function () {
    $response = $this->actingAs($this->customer)->get(route('bookings.calendar', $this->booking))->assertOk();

    $response->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->assertDownload("booking-{$this->booking->id}.ics");
    $ics = $response->getContent();
    $unfolded = str_replace("\r\n ", '', $ics);

    expect($ics)->toStartWith("BEGIN:VCALENDAR\r\n")->toEndWith("END:VCALENDAR\r\n")
        ->and(collect(explode("\r\n", $ics))->every(fn ($l) => strlen($l) <= 75))->toBeTrue()
        ->and($unfolded)->toContain('DTSTART:20270104T080000Z') // 10:00 Riga in winter = 08:00 UTC
        ->toContain('SUMMARY:Colour\, cut\; and wash with a very long name that needs folding with')
        ->toContain("UID:booking-{$this->booking->id}@")
        ->toContain('STATUS:CONFIRMED');
});

test('the booking page offers it only for upcoming confirmed bookings', function () {
    $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))->assertSee(route('bookings.calendar', $this->booking));

    $this->booking->forceFill(['status' => BookingStatus::Cancelled])->save();
    $this->get(route('bookings.show', $this->booking))->assertDontSee(route('bookings.calendar', $this->booking));
});

test('another customer cannot download it', function () {
    $this->actingAs(User::factory()->create())->get(route('bookings.calendar', $this->booking))->assertForbidden();
    auth()->logout();
    $this->get(route('bookings.calendar', $this->booking))->assertRedirect(route('login'));
});
