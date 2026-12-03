<?php

namespace App\Services\Lookups;

use App\Enums\Learning\ClassStatus;
use App\Models\ClassSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Scheduled classes as attendance-desk picker options: the value is the session uuid the register
 * route takes, and the description repeats the state the desk shows for that class.
 */
final class SessionOptions
{
    private const LIMIT = 20;

    /** @return list<array{value: string, label: string, description: string}> */
    public function sessions(string $query): array
    {
        return ClassSession::query()
            ->with(['offering.curriculumCourse.course:id,code'])
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'title', $query);
                $builder->orWhereHas(
                    'offering.curriculumCourse.course',
                    fn (Builder $course) => LikeSearch::contains($course, 'code', $query),
                );
            })
            ->orderByDesc('starts_at')->orderBy('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (ClassSession $session): array => [
                'value' => $session->id,
                'label' => $this->label($session),
                'description' => $this->state($session),
            ])
            ->all();
    }

    private function label(ClassSession $session): string
    {
        $code = $session->offering?->curriculumCourse?->course?->code
            ?? (string) $session->offering?->external_offering_id;
        $starts = $session->starts_at->timezone(config('app.timezone'));

        return "{$session->title} — {$code} · ".$starts->format('d M Y H:i');
    }

    /** The same four states AttendanceDeskPage reports for a class row. */
    private function state(ClassSession $session): string
    {
        $now = CarbonImmutable::now();

        return match (true) {
            $session->status === ClassStatus::Cancelled => 'cancelled',
            $session->status === ClassStatus::Held || $session->ends_at->isBefore($now) => 'closed',
            $session->starts_at->isBefore($now) => 'open',
            default => 'scheduled',
        };
    }
}
