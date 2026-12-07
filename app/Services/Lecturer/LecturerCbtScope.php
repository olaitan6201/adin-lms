<?php

namespace App\Services\Lecturer;

use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Models\QuestionBank;
use App\Models\User;
use App\Services\Insights\InsightScope;
use App\Services\Insights\ReportAudience;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The CBT records a lecturer may open: the offerings they teach, the courses behind those offerings,
 * and the refusal a record outside that scope earns at every desk endpoint.
 */
final class LecturerCbtScope
{
    public function __construct(private readonly InsightScope $insights) {}

    /** @return list<string> */
    public function offeringIds(User $user): array
    {
        return $this->offerings($user)->pluck('id')->map(fn ($id): string => (string) $id)->all();
    }

    /**
     * The curriculum courses behind the offerings this lecturer teaches: the courses whose banks and
     * examination items the desk may open.
     *
     * @return list<string>
     */
    public function courseIds(User $user): array
    {
        return $this->offerings($user)
            ->addSelect('cc.course_id')
            ->pluck('course_id')
            ->map(fn ($id): string => (string) $id)
            ->filter(fn (string $id): bool => $id !== '')
            ->unique()
            ->values()
            ->all();
    }

    public function teaches(User $user, string $offeringId): bool
    {
        return $this->offerings($user)->where('o.id', $offeringId)->exists();
    }

    public function teachesSitting(User $user, Examination $exam): bool
    {
        $exam->loadMissing('item:id,gradebook_id');
        $item = $exam->item;

        return $item !== null && $this->teachesItem($user, $item);
    }

    public function teachesItem(User $user, AssessmentItem $item): bool
    {
        $item->loadMissing('gradebook:id,offering_id');
        $offeringId = $item->gradebook?->offering_id;

        return $offeringId !== null && $this->teaches($user, (string) $offeringId);
    }

    public function teachesBank(User $user, QuestionBank $bank): bool
    {
        return $bank->course_id !== null && $this->teachesCourse($user, (string) $bank->course_id);
    }

    public function teachesCourse(User $user, string $courseId): bool
    {
        return in_array($courseId, $this->courseIds($user), true);
    }

    private function offerings(User $user): QueryBuilder
    {
        return $this->insights->offerings($user, ReportAudience::Lecturer);
    }
}
