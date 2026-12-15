<?php

namespace App\Http\Requests\Booking;

use App\Policies\BookingPolicy;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A learner asking for one published time. Only the shape of the ask is settled here: which slot and what for.
 * Whether this learner may have that time at all is answered by the policy inside the writer, which reads it
 * under the slot's row lock rather than from the card the browser was holding.
 */
class FileBookingRequest extends FormRequest
{
    public function authorize(BookingPolicy $policy): bool
    {
        return $policy->browse($this->user());
    }

    public function rules(): array
    {
        return [
            'slot' => ['required', 'uuid', 'exists:booking_slots,id'],
            'purpose' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'slot.required' => 'Choose the time you are asking for from the board.',
            'slot.exists' => 'That time is no longer offered. Choose another one from the board.',
        ];
    }
}
