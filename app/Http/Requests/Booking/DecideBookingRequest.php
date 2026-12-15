<?php

namespace App\Http\Requests\Booking;

use App\Enums\BookingState;
use App\Policies\BookingPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The lecturer's answer to a learner's ask. Four answers are offered because they are the four a desk can make
 * for someone else's request: accept it, refuse it, or record how the meeting went once the time has passed.
 *
 * `Cancelled` is deliberately absent. A learner gives their own seat back; a lecturer who cannot keep a time
 * takes the slot down, which frees every seat on it at once and tells each of them.
 */
class DecideBookingRequest extends FormRequest
{
    /** @var list<BookingState> */
    private const ANSWERS = [
        BookingState::Confirmed,
        BookingState::Declined,
        BookingState::Completed,
        BookingState::NoShow,
    ];

    public function authorize(BookingPolicy $policy): bool
    {
        return $policy->publish($this->user());
    }

    public function rules(): array
    {
        return [
            'state' => ['required', Rule::enum(BookingState::class)->only(self::ANSWERS)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function outcome(): BookingState
    {
        return BookingState::from((string) $this->validated('state'));
    }
}
