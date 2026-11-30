<?php

namespace App\Http\Requests\Admin\Settings;

use App\Enums\NotificationCadence;
use App\Enums\NotificationCategory;
use App\Enums\NotificationChannel;
use App\Services\Notifications\NotificationPreferenceCatalogue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the whole preference surface server-side: every notice family, every
 * channel per family, one cadence per family and every quiet-hours switch.
 */
final class UpdateNotificationPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'categories' => ['required', 'array:'.implode(',', NotificationCategory::values())],
            'quiet_hours' => ['required', 'array:'.implode(',', $this->switchKeys())],
        ];
        foreach (NotificationCategory::cases() as $category) {
            $rules["categories.$category->value"] = ['required', 'array'];
            $rules["categories.$category->value.cadence"] = ['required', Rule::in(NotificationCadence::values())];
            $rules["categories.$category->value.channels"] = ['required', 'array:'.implode(',', NotificationChannel::values())];
            foreach (NotificationChannel::cases() as $channel) {
                $rules["categories.$category->value.channels.$channel->value"] = ['required', 'boolean'];
            }
        }

        foreach ($this->switchKeys() as $key) {
            $rules["quiet_hours.$key"] = ['required', 'boolean'];
        }

        return $rules;
    }

    /**
     * @return array<string, array{cadence: string, channels: array<string, bool>}>
     */
    public function categories(): array
    {
        return $this->validated('categories');
    }

    /** @return array<string, bool> */
    public function switches(): array
    {
        return array_map('boolval', $this->validated('quiet_hours'));
    }

    /** @return list<string> */
    private function switchKeys(): array
    {
        return array_column(NotificationPreferenceCatalogue::SWITCHES, 'key');
    }
}
