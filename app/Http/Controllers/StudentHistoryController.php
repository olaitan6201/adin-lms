<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\StudentPhoto;
use App\Services\Admin\StudentRecordView;
use Inertia\Inertia;
use Inertia\Response;

class StudentHistoryController extends Controller
{
    public function __invoke(Student $student, StudentRecordView $record): Response
    {
        $details = $record->read($student);

        return Inertia::render('Staff/StudentHistory', [
            'student' => $student->only('matric_number', 'source_name', 'source_email') + [
                'status' => $student->status?->value,
                'photo' => StudentPhoto::where('student_id', $student->id)->exists() ? route('students.photo', $student) : null,
            ],
            'sessions' => $details['sessions'],
            'records' => $details['records'],
        ]);
    }
}
