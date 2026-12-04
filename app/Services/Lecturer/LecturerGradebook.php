<?php

namespace App\Services\Lecturer;

use App\Models\Gradebook;
use App\Models\Offering;
use App\Models\User;
use App\Policies\AssessmentItemPolicy;
use App\Services\Admin\GradebookHistory;
use App\Services\Admin\GradebookRows;
use App\Services\Assessment\GradebookRelease;
use App\Services\Lookups\OfferingLabels;

/**
 * The lecturer Gradebook desk: the score sheet, weights, result workflow and history for one
 * allocated offering. Marks and results stay in the assessment domain; this service only reads
 * them for the lecturer role and names the score and compute endpoints the desk may call.
 */
final class LecturerGradebook
{
    public function __construct(
        private readonly GradebookRows $rows,
        private readonly GradebookHistory $history,
        private readonly GradebookRelease $release,
        private readonly LecturerGradebookSheet $sheet,
        private readonly LecturerGradebookPolicy $policy,
        private readonly AssessmentItemPolicy $access,
    ) {}

    /** @return array<string, mixed> */
    public function build(User $user, ?Offering $offering): array
    {
        $book = $offering === null ? null : $this->book($offering);
        $canMark = $offering !== null && $this->access->teaches($user, $offering);
        $read = $book === null ? $this->rows->blank() : $this->rows->for($book);

        return [
            'course' => $offering === null ? null : $this->course($offering),
            'sheet' => $this->sheet->build($offering, $book, $read, $canMark),
            'policy' => $book === null ? null : $this->policy->build($book),
            'history' => $book === null ? [] : $this->history->for($book),
            'release' => $book === null ? null : $this->release->panel($book),
            'capabilities' => [
                'mark' => $canMark,
                'publish' => $offering !== null && $this->access->examOfficer($user),
            ],
            'routes' => [
                'page' => route('lecturer.gradebook.index', absolute: false),
                'offerings' => route('lecturer.gradebook.offerings', absolute: false),
                'publish' => $offering === null
                    ? null
                    : route('lecturer.gradebook.publish', ['offering' => $offering->id], absolute: false),
                'import' => $offering === null
                    ? null
                    : route('lecturer.gradebook.import', ['offering' => $offering->id], absolute: false),
            ],
        ];
    }

    private function book(Offering $offering): ?Gradebook
    {
        return Gradebook::query()->where('offering_id', $offering->id)->orderBy('id')->first();
    }

    /** @return array<string, string> */
    private function course(Offering $offering): array
    {
        return [
            'id' => (string) $offering->id,
            'code' => $offering->curriculumCourse?->course?->code ?? 'Course',
            'label' => OfferingLabels::label($offering),
            'title' => $offering->curriculumCourse?->title ?? 'Offering without a title',
            'reference' => (string) $offering->external_offering_id,
            'session' => (string) $offering->semester?->session?->label,
            'semester' => $offering->semester ? 'Semester '.$offering->semester->position : '',
        ];
    }
}
