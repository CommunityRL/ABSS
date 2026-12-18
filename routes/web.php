<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\AvailabilityExceptionController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\Employee\ScheduleController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RatingController;
use Illuminate\Support\Facades\Route;

/*
 * Access layers (SDD 9.2): 'auth' = logged in, 'active' = account not deactivated,
 * 'role:x' = coarse role gate, then policies inside controllers for record ownership.
 * Every POST/PUT/DELETE route is CSRF-protected by the web middleware group.
 */

// Public catalog (FR-06).
Route::get('/', [CatalogController::class, 'index'])->name('home');
Route::get('/services/{service}', [CatalogController::class, 'show'])->name('services.show');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login');

    // CR-08 (proposed): password reset by emailed link.
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::put('/profile/notifications', [ProfileController::class, 'updateNotifications'])->name('profile.notifications');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/profile/export', [ProfileController::class, 'export'])->name('profile.export');

    // Shared by all roles; BookingPolicy decides who may see or change which booking.
    Route::get('/bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
    Route::get('/bookings/{booking}/calendar.ics', [BookingController::class, 'calendar'])->name('bookings.calendar');
    Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    Route::get('/bookings/{booking}/reschedule', [BookingController::class, 'editReschedule'])->name('bookings.reschedule');
    Route::post('/bookings/{booking}/reschedule', [BookingController::class, 'reschedule']);
    Route::delete('/exceptions/{exception}', [AvailabilityExceptionController::class, 'destroy'])->name('exceptions.destroy');

    Route::middleware('role:customer')->group(function () {
        Route::get('/availability', [BookingController::class, 'availability'])->name('availability');
        Route::get('/my/bookings', [BookingController::class, 'index'])->name('bookings.index');
        Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store');
        Route::post('/bookings/{booking}/rating', [RatingController::class, 'store'])->name('bookings.rate');
    });

    Route::middleware('role:employee')->prefix('employee')->name('employee.')->group(function () {
        Route::get('/', [ScheduleController::class, 'bookings'])->name('dashboard');
        Route::get('/schedule', [ScheduleController::class, 'schedule'])->name('schedule');
        Route::post('/exceptions', [ScheduleController::class, 'storeException'])->name('exceptions.store');
        // CR-10: the employee marks their own finished sessions (same action as the admin one; BookingPolicy limits it).
        Route::post('/bookings/{booking}/status', [Admin\BookingController::class, 'recordOutcome'])->name('bookings.status');
    });

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', Admin\DashboardController::class)->name('dashboard');

        Route::resource('services', Admin\ServiceController::class)->except(['show', 'destroy']);
        Route::resource('employees', Admin\EmployeeController::class)->except(['show', 'destroy']);

        Route::get('/employees/{employee}/schedule', [Admin\ScheduleController::class, 'show'])->name('employees.schedule');
        Route::post('/employees/{employee}/weekly', [Admin\ScheduleController::class, 'storeWeekly'])->name('weekly.store');
        Route::put('/weekly/{block}', [Admin\ScheduleController::class, 'updateWeekly'])->name('weekly.update');
        Route::delete('/weekly/{block}', [Admin\ScheduleController::class, 'destroyWeekly'])->name('weekly.destroy');
        Route::post('/employees/{employee}/exceptions', [Admin\ScheduleController::class, 'storeException'])->name('exceptions.store');

        Route::get('/bookings', [Admin\BookingController::class, 'index'])->name('bookings.index');

        Route::get('/admins', [Admin\AdminAccountController::class, 'index'])->name('admins.index');
        Route::post('/admins', [Admin\AdminAccountController::class, 'store'])->name('admins.store');
        Route::put('/admins/{admin}/active', [Admin\AdminAccountController::class, 'updateActive'])->name('admins.active');

        Route::get('/customers', [Admin\CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [Admin\CustomerController::class, 'show'])->name('customers.show');
        Route::put('/customers/{customer}/active', [Admin\CustomerController::class, 'updateActive'])->name('customers.active');
        Route::get('/customers/{customer}/edit', [Admin\CustomerController::class, 'edit'])->name('customers.edit');
        Route::delete('/customers/{customer}', [Admin\CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::get('/customers/{customer}/export', [Admin\CustomerController::class, 'export'])->name('customers.export');
        Route::put('/customers/{customer}', [Admin\CustomerController::class, 'update'])->name('customers.update');
        Route::post('/customers/{customer}/password-reset', [Admin\CustomerController::class, 'sendPasswordReset'])->name('customers.password-reset');
        Route::get('/customers/{customer}/book', [Admin\CustomerController::class, 'book'])->name('customers.book');
        Route::post('/customers/{customer}/bookings', [Admin\CustomerController::class, 'storeBooking'])->name('customers.bookings.store');
        Route::post('/bookings/{booking}/status', [Admin\BookingController::class, 'recordOutcome'])->name('bookings.status');

        Route::get('/reports', [Admin\ReportController::class, 'index'])->name('reports');
        Route::get('/audit', [Admin\ReportController::class, 'audit'])->name('audit');
        Route::get('/ratings', [Admin\RatingController::class, 'index'])->name('ratings');
    });
});
