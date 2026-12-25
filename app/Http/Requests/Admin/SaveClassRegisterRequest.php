<?php

namespace App\Http\Requests\Admin;

use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\ClassSession;
use App\Services\Learning\ClassRoster;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveClassRegisterRequest extends FormRequest
{
    /** @var array<string, string>|null */
    private ?array $persisted = null;

    /** @var list<string>|null */
    private ?array $markable = null;

    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'marks' => ['required', 'array', 'min:1', 'max:200'],
            'marks.*.status' => ['required', Rule::enum(AttendanceStatus::class)],
            'marks.*.reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ];
    }

    public function after(Validator $validator, ClassRoster $roster): Closure
    {
        return function () use ($roster, $validator): void {
            if ($this->classSession()->status === ClassStatus::Cancelled) {
                $validator->errors()->add('marks', 'This class was cancelled, so attendance cannot be recorded.');

                return;
            }

            foreach ($this->marks() as $userId => $mark) {
                $this->check($roster, $validator, $mark['reason'], $mark['status'], $userId);
            }
        };
    }

    /** @return array<string, array{status: string, reason: string|null}> */
    public function marks(): array
    {
        $submitted = (array) ($this->validated('marks') ?? []);

        return array_map(fn (array $mark): array => [
            'status' => (string) ($mark['status'] ?? ''),
            'reason' => filled($mark['reason'] ?? null) ? trim((string) $mark['reason']) : null,
        ], $submitted);
    }

    /** @param  array{status: string, reason: string|null}  $mark */
    private function check(ClassRoster $roster, Validator $validator, ?string $reason, string $status, string $userId): void
    {
        if (! in_array($userId, $this->markable($roster), true)) {
            $validator->errors()->add("marks.{$userId}.user_id", 'Select a learner registered or a lecturer allocated on this offering.');

            return;
        }

        $recorded = $this->persisted($roster)[$userId] ?? '';

        if ($recorded !== '' && $recorded !== $status && $reason === null) {
            $validator->errors()->add("marks.{$userId}.reason", 'Explain the attendance correction.');
        }
    }

    private function classSession(): ClassSession
    {
        $session = $this->route('session');

        return $session instanceof ClassSession ? $session : ClassSession::query()->findOrFail($session);
    }

    /** @return array<string, string> */
    private function persisted(ClassRoster $roster): array
    {
        return $this->persisted ??= $roster->marks($this->classSession());
    }

    /** @return list<string> */
    private function markable(ClassRoster $roster): array
    {
        if ($this->markable === null) {
            $offering = $this->classSession()->offering()->firstOrFail();
            $this->markable = array_values(array_unique([
                ...array_column($roster->participants($offering), 'value'),
                ...array_column($roster->staff($offering), 'value'),
            ], SORT_REGULAR));
        }

        return $this->markable;
    }
}
