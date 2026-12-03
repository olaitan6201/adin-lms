<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Services\Lecturer\LecturerClassroom;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ClassroomController extends Controller
{
    public function __construct(private readonly LecturerClassroom $classroom) {}

    public function __invoke(Request $request): Response
    {
        return Inertia::render('Lecturer/Classroom', [
            'classroom' => $this->classroom->build($request->user()),
        ]);
    }
}
