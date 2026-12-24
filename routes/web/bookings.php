<?php

use App\Http\Controllers\Booking\AvailabilityDeskController;
use App\Http\Controllers\Booking\AvailabilityLookupController;
use App\Http\Controllers\Booking\BookingBoardController;
use App\Http\Controllers\Booking\BookingLookupController;
use Illuminate\Support\Facades\Route;

/**
 * Booking, both sides of it, in one module.
 *
 * The lecturer half is their own register of offered times; the learner half is the board those times make and the
 * asks sitting on them. Neither side is scoped by the url it was handed: the desk reads the actor's lecturer or
 * student profile, and every write rechecks ownership under the slot's row lock so two learners reaching the last
 * seat cannot both be told they hold it. The two lookups exist so nobody has to type a staff number or a course
 * code from memory, and each is filtered to the references that actor may actually reference.
 */
Route::middleware(['auth', 'lecturer'])
    ->prefix('lecturer/availability')
    ->name('lecturer.availability.')
    ->group(function (): void {
        Route::get('/', [AvailabilityDeskController::class, 'index'])
            ->middleware('cache.headers:private;no_store')
            ->name('index');
        Route::post('/', [AvailabilityDeskController::class, 'store'])
            ->middleware('throttle:20,1,bookings')
            ->name('store');
        Route::get('courses', AvailabilityLookupController::class)
            ->middleware('throttle:60,1,bookings')
            ->name('courses');
        Route::post('slots/{slot}/withdraw', [AvailabilityDeskController::class, 'withdraw'])
            ->whereUuid('slot')
            ->middleware('throttle:30,1,bookings')
            ->name('withdraw');
        Route::post('bookings/{booking}/decide', [AvailabilityDeskController::class, 'decide'])
            ->whereUuid('booking')
            ->middleware('throttle:30,1,bookings')
            ->name('decide');
    });

Route::middleware(['auth', 'student'])
    ->prefix('student/bookings')
    ->name('student.bookings.')
    ->group(function (): void {
        Route::get('/', [BookingBoardController::class, 'index'])
            ->middleware('cache.headers:private;no_store')
            ->name('index');
        Route::get('lecturers', BookingLookupController::class)
            ->middleware('throttle:60,1,bookings')
            ->name('lecturers');
        Route::post('/', [BookingBoardController::class, 'store'])
            ->middleware('throttle:20,1,bookings')
            ->name('store');
        Route::post('{booking}/cancel', [BookingBoardController::class, 'cancel'])
            ->whereUuid('booking')
            ->middleware('throttle:30,1,bookings')
            ->name('cancel');
    });
