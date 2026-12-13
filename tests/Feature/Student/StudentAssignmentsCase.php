<?php

namespace Tests\Feature\Student;

use Tests\Support\BuildsAssignmentRegister;

/**
 * The shared reading of the learner's assignment register props: the exact key order each part promises.
 */
abstract class StudentAssignmentsCase extends StudentOverviewCase
{
    use BuildsAssignmentRegister;

    protected const PROPS = ['description', 'rows', 'outstanding', 'outstandingLabel', 'rules', 'submissions', 'feedback', 'note', 'calendarHref'];

    protected const ROW = ['id', 'title', 'code', 'due', 'state', 'tone', 'score', 'href', 'actionLabel'];

    protected const RULES = ['subtitle', 'formats', 'maxSize', 'late', 'revision', 'individualOrGroup'];

    protected const UPLOAD = ['id', 'title', 'filename', 'size', 'submitted', 'receipt', 'state', 'tone'];

    protected const MARK = ['id', 'title', 'code', 'feedback', 'score'];

    /** @return array<string, mixed> */
    protected function register(): array
    {
        return $this->data('/student/assignments')['assignments'];
    }
}
