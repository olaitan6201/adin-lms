<?php

namespace App\Http\Requests\Admin;

use App\Enums\CalendarEventKind;
use App\Models\CalendarEvent;
use App\Services\Admin\CalendarDeskPage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the calendar desk event form. The accepted date window is the window the
 * desk publishes, so a saved date is always visible after the redirect.
 */
final class StoreCalendarEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CalendarEvent::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $first = CarbonImmutable::now(config('app.timezone'))->subDays(CalendarDeskPage::LOOKBACK_DAYS)->toDateString();
        $last = CarbonImmutable::now(config('app.timezone'))->addDays(CalendarDeskPage::LOOKAHEAD_DAYS)->toDateString();

        return [
            'title' => ['required', 'string', 'max:191', 'regex:/\S/'],
            'kind' => ['required', Rule::enum(CalendarEventKind::class)->only(CalendarEventKind::recordable())],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$first, 'before_or_equal:'.$last],
            'time' => ['required', 'date_format:H:i'],
            'reference' => ['nullable', 'string', 'max:191', Rule::exists('courses', 'code')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'date.after_or_equal' => 'The calendar desk shows dates from '.CalendarDeskPage::LOOKBACK_DAYS.' days ago, so choose a date from then onwards.',
            'date.before_or_equal' => 'The calendar desk shows dates up to '.CalendarDeskPage::LOOKAHEAD_DAYS.' days ahead, so choose an earlier date.',
            'reference.exists' => 'Choose the course from the catalogue list; the desk only records dates against a course it can see.',
        ];
    }
}
