<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\StudentPhoto;
use App\Models\User;
use App\Services\Admin\StudentRecordView;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudentHistoryController extends Controller
{
    public function __invoke(Request $request, Student $student, StudentRecordView $record): Response
    {
        $details = $record->read($student);

        return Inertia::render('Staff/StudentHistory', [
            'return' => $this->returnDoor($request->user(), $student),
            'student' => $student->only('matric_number', 'source_name', 'source_email') + [
                'status' => $student->status?->value,
                'photo' => StudentPhoto::where('student_id', $student->id)->exists() ? route('students.photo', $student) : null,
            ],
            'sessions' => $details['sessions'],
            'records' => $details['records'],
        ]);
    }

    /**
     * The door this ledger was reached through. A learner reading their own record has no register to return to,
     * and a register link they would be refused at is worse than none. Any other viewer holds the roster read that
     * StudentPolicy::viewHistory() required to open this page, so the register is a door they may open.
     *
     * @return array{href: string, label: string}
     */
    private function returnDoor(User $viewer, Student $student): array
    {
        if ($student->user_id === $viewer->id) {
            return ['href' => route('student.overview', absolute: false), 'label' => 'Back to my overview'];
        }

        return ['href' => route('students.index', absolute: false), 'label' => 'Back to the student register'];
    }
}
