<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Rating;
use App\Models\User;

/**
 * CR-15: everything stored about one customer, in a readable form (GDPR right of access).
 * Other people's personal data is left out: employees appear by name only, as on the booking page.
 */
final class PersonalDataExport
{
    public static function for(User $customer): array
    {
        $local = fn ($t) => $t ? Format::local($t, 'Y-m-d H:i') : null;

        return [
            'exported_at' => Format::local(now(), 'Y-m-d H:i').' (Riga time)',
            'account' => [
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'messages_by' => $customer->notify_via->label(),
                'created' => $local($customer->created_at),
                'active' => $customer->is_active,
            ],
            'bookings' => Booking::where('customer_id', $customer->id)->with('employee')->orderBy('starts_at_utc')->get()
                ->map(fn (Booking $b) => [
                    'booking' => $b->id,
                    'service' => $b->service_name_snapshot,
                    'employee' => $b->employee->name,
                    'starts' => $local($b->starts_at_utc),
                    'ends' => $local($b->ends_at_utc),
                    'price_eur' => number_format($b->price_cents_snapshot / 100, 2, '.', ''),
                    'status' => $b->status->value,
                    'note' => $b->customer_note,
                    'booked_at' => $local($b->created_at),
                    'cancelled_at' => $local($b->cancelled_at_utc),
                ])->all(),
            'ratings' => Rating::where('customer_id', $customer->id)->orderBy('id')->get()
                ->map(fn (Rating $r) => [
                    'booking' => $r->booking_id,
                    'stars' => $r->stars,
                    'comment' => $r->comment,
                    'given_at' => $local($r->created_at),
                ])->all(),
        ];
    }

    public static function download(User $customer)
    {
        return response()->streamDownload(
            fn () => print json_encode(self::for($customer), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'abss-my-data-'.now(config('booking.timezone'))->format('Y-m-d').'.json',
            ['Content-Type' => 'application/json; charset=UTF-8'],
        );
    }
}
