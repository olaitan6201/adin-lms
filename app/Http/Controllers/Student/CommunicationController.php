<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Student\StudentCommunication;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CommunicationController extends Controller
{
    public function __invoke(Request $request, StudentCommunication $communication): Response
    {
        return Inertia::render('Student/Communication', [
            'communication' => $communication->build($request->user()),
        ]);
    }
}
