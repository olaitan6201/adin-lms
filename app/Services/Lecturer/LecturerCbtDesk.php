<?php

namespace App\Services\Lecturer;

use App\Enums\QuestionBankAccess;
use App\Models\User;
use App\Policies\AssessmentItemPolicy;
use App\Services\Admin\CbtBankRows;
use App\Services\Admin\CbtDeskDefaults;
use App\Services\Admin\CbtExamRows;
use App\Services\Admin\CbtIntegrityLog;

/**
 * The lecturer CBT desk: the shared bank, sitting and integrity reads narrowed to the courses and
 * offerings this lecturer teaches. Authoring and scheduling stay behind the examination permission.
 */
final class LecturerCbtDesk
{
    public function __construct(
        private readonly LecturerCbtScope $scope,
        private readonly CbtBankRows $banks,
        private readonly CbtExamRows $exams,
        private readonly CbtIntegrityLog $log,
        private readonly AssessmentItemPolicy $access,
    ) {}

    /** @return array<string, mixed> */
    public function read(User $user): array
    {
        $officer = $this->access->examOfficer($user);
        $banks = array_map(
            fn (array $row): array => $this->openable($row, $officer),
            $this->banks->rows($this->scope->courseIds($user), 'lecturer.cbt.banks.show'),
        );
        $exams = $this->exams->rows($this->scope->offeringIds($user), 'lecturer.cbt.examinations.show');

        return [
            'banks' => array_values($banks),
            'exams' => $exams,
            'log' => $this->log->latest(array_column($exams, 'id')),
            'counts' => [
                'banks' => count($banks),
                'exams' => count($exams),
                'accommodations' => array_sum(array_column($exams, 'accommodations')),
            ],
            'capabilities' => [
                'author' => $officer,
            ],
            'defaults' => CbtDeskDefaults::read(),
            'routes' => [
                'page' => route('lecturer.cbt', absolute: false),
                'courses' => route('lecturer.cbt.courses', absolute: false),
                'items' => route('lecturer.cbt.items', absolute: false),
                'blueprint' => route('lecturer.cbt.blueprint', absolute: false),
                'questions' => route('lecturer.cbt.questions.store', absolute: false),
                'examinations' => route('lecturer.cbt.examinations.store', absolute: false),
            ],
        ];
    }

    /**
     * An officer-restricted bank keeps its row, with the access pill naming the rule, but a lecturer
     * without the examination permission is given no address that would return its question text.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function openable(array $row, bool $officer): array
    {
        if ($officer || $row['access'] !== QuestionBankAccess::Restricted->value) {
            return $row;
        }

        return [...$row, 'detail' => null];
    }
}
