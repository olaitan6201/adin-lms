<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Requests\Assessment\ProctorFrameRequest;
use App\Models\AttemptObservation;
use App\Models\ExaminationAttempt;
use App\Services\Assessment\PrivateFrames;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The two doors a webcam frame passes through: the candidate's paper writes, an invigilator reads.
 *
 * Which attempt, whether it is running, whether the sitting armed the camera and whether the candidate
 * accepted those rules are all settled inside `PrivateFrames` under the locked attempt row — a page that
 * posts to this door owns nothing it is asserting. Reading is the mark gate with no exceptions: a frame
 * is a piece of a person's face, and the only people promised sight of it are the ones who mark the paper.
 */
class ProctoringController
{
    public function store(ProctorFrameRequest $request, ExaminationAttempt $attempt, PrivateFrames $frames): JsonResponse
    {
        $observation = $frames->capture($attempt, $request->file('frame'));

        return response()->json(['captured_at' => $observation->captured_at->toIso8601String()], 201);
    }

    public function show(string $observation, PrivateFrames $frames): StreamedResponse
    {
        $frame = AttemptObservation::with('attempt.exam.item')->findOrFail($observation);
        Gate::authorize('mark', $frame->attempt->exam->item);

        return $frames->frame($frame);
    }
}
