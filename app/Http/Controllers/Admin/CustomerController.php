<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use App\Notifications\EmployeeBookingUpdate;
use App\Services\AuditLogger;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\CustomerAccountService;
use App\Services\Notifier;
use App\Support\ContactRules;
use App\Support\Format;
use App\Support\PersonalDataExport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** CR-11 (proposed): customer accounts for administrators: search, history, deactivate/reactivate. */
class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'in:active,inactive'],
        ]);
        $now = CarbonImmutable::now('UTC');

        $customers = User::where('role', Role::Customer)
            ->when($filters['q'] ?? null, function (Builder $q, string $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->when(($filters['state'] ?? null) === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when(($filters['state'] ?? null) === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->withCount([
                'customerBookings as bookings_count',
                'customerBookings as upcoming_count' => fn (Builder $q) => $q->where('status', BookingStatus::Confirmed)->where('starts_at_utc', '>', $now),
                'customerBookings as no_show_count' => fn (Builder $q) => $q->where('status', BookingStatus::NoShow),
            ])
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.customers.index', compact('customers', 'filters'));
    }

    public function show(User $customer): View
    {
        abort_unless($customer->hasRole(Role::Customer), 404);

        $bookings = $customer->customerBookings()->with(['employee', 'rating'])->orderByDesc('starts_at_utc')->paginate(20);
        $counts = $customer->customerBookings()->toBase()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.customers.show', compact('customer', 'bookings', 'counts'));
    }

    public function updateActive(Request $request, User $customer, CustomerAccountService $accounts): RedirectResponse
    {
        abort_unless($customer->hasRole(Role::Customer), 404);
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];

        $accounts->setActive($request->user(), $customer, (bool) $active);

        return redirect()->route('admin.customers.show', $customer)
            ->with('status', $active ? "{$customer->name}'s account was reactivated." : "{$customer->name}'s account was deactivated. They can no longer log in or book.");
    }

    /** CR-12: correct a customer's details (they keep changing their own password). */
    public function edit(User $customer): View
    {
        abort_unless($customer->hasRole(Role::Customer), 404);
        $this->assertNotDeleted($customer);

        return view('admin.customers.edit', compact('customer'));
    }

    public function update(Request $request, User $customer, AuditLogger $audit): RedirectResponse
    {
        abort_unless($customer->hasRole(Role::Customer), 404);
        $this->assertNotDeleted($customer);
        ContactRules::normalise($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($customer->id)],
            ...ContactRules::rules(),
        ], ContactRules::messages());

        $customer->update($data);
        // Field names only: the audit log never stores personal values it does not need.
        $audit->log($request->user(), 'CUSTOMER_UPDATED', $customer, ['fields' => array_keys($customer->getChanges())]);

        return redirect()->route('admin.customers.show', $customer)->with('status', "{$customer->name}'s details were saved.");
    }

    /** CR-12: the administrator never sees or sets the password; the customer gets a reset link (CR-08). */
    public function sendPasswordReset(Request $request, User $customer, AuditLogger $audit): RedirectResponse
    {
        abort_unless($customer->hasRole(Role::Customer), 404);
        $this->assertNotDeleted($customer);

        $status = Password::sendResetLink(['email' => $customer->email]);
        if ($status !== Password::RESET_LINK_SENT) {
            return back()->with('error', 'A reset link was sent to this customer very recently. Try again in a minute.');
        }
        $audit->log($request->user(), 'PASSWORD_RESET_LINK_SENT', $customer);

        return back()->with('status', "A password reset link was sent to {$customer->email}.");
    }

    /** CR-12: book on the customer's behalf, e.g. for a phone call. Same rules and slots as the customer sees. */
    public function book(Request $request, User $customer, AvailabilityService $availability): View
    {
        abort_unless($customer->hasRole(Role::Customer), 404);
        $this->assertNotDeleted($customer);
        $input = $request->validate([
            'service' => ['nullable', 'integer'],
            'employee' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $services = Service::where('is_active', true)->orderBy('name')->get();
        $service = $services->firstWhere('id', $input['service'] ?? null);
        $employees = $service ? $service->employees()->where('is_active', true)->orderBy('name')->get() : collect();
        $employee = $employees->firstWhere('id', $input['employee'] ?? null);
        $date = $input['date'] ?? Format::today();

        $slots = $service && $employee && $availability->isBookable($employee, $service)
            ? $availability->availableStarts($employee, $service->duration_minutes, CarbonImmutable::parse($date, config('booking.timezone')), CarbonImmutable::now('UTC'))
            : [];

        return view('admin.customers.book', compact('customer', 'services', 'service', 'employees', 'employee', 'date', 'slots'));
    }

    public function storeBooking(Request $request, User $customer, BookingService $bookings, Notifier $notifier): RedirectResponse
    {
        abort_unless($customer->hasRole(Role::Customer), 404);
        $this->assertNotDeleted($customer);
        $input = $request->validate([
            'service_id' => ['required', 'integer'],
            'employee_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date_format:Y-m-d H:i:s'],
            'customer_note' => ['nullable', 'string', 'max:500'],
        ]);

        $booking = $bookings->create(
            $customer,
            (int) $input['employee_id'],
            (int) $input['service_id'],
            CarbonImmutable::createFromFormat('Y-m-d H:i:s', $input['starts_at'], 'UTC'),
            $input['customer_note'] ?? null,
            $request->user(),
        );
        $notifier->send($customer, new BookingConfirmed($booking));
        $notifier->send($booking->employee, new EmployeeBookingUpdate($booking, EmployeeBookingUpdate::BOOKED)); // CR-13

        return redirect()->route('bookings.show', $booking)->with('status', "Booking #{$booking->id} for {$customer->name} is confirmed.");
    }

    /** CR-14: delete (anonymise) a customer's account at their request, e.g. by phone or email. */
    public function destroy(Request $request, User $customer, CustomerAccountService $accounts): RedirectResponse
    {
        abort_unless($customer->hasRole(Role::Customer), 404);
        $request->validate(['confirm' => ['required', 'in:DELETE']], ['confirm.in' => 'Type DELETE to confirm.', 'confirm.required' => 'Type DELETE to confirm.']);

        $accounts->anonymise($request->user(), $customer);

        return redirect()->route('admin.customers.show', $customer)->with('status', 'The account was deleted: personal details removed, booking history kept anonymously.');
    }

    /** CR-15: export a customer's data when they ask by phone or email. */
    public function export(Request $request, User $customer, AuditLogger $audit)
    {
        abort_unless($customer->hasRole(Role::Customer), 404);
        $audit->log($request->user(), 'PERSONAL_DATA_EXPORTED', $customer);

        return PersonalDataExport::download($customer);
    }

    /** CR-14: a deleted (anonymised) account cannot be edited, booked for or sent links, even by URL. */
    private function assertNotDeleted(User $customer): void
    {
        if ($customer->anonymised_at) {
            throw new BusinessRuleException('This account was deleted at the customer\'s request.');
        }
    }
}
