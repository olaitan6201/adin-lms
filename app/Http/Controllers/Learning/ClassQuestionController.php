<?php

namespace App\Http\Controllers\Learning;

use App\Enums\Learning\ClassStatus;
use App\Http\Requests\Learning\ClassQuestionRequest;
use App\Http\Resources\Learning\ClassQuestionResource;
use App\Models\ClassQuestion;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Policies\ClassQuestionPolicy;
use App\Services\Learning\ClassQuestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ClassQuestionController
{
    public function __construct(private ClassQuestionPolicy $policy, private ClassQuestions $questions) {}

    public function index(Request $request, Offering $offering, ClassSession $session): JsonResponse
    {
        $staff = $this->policy->audience($request->user(), $offering, $session);
        $writable = $session->status !== ClassStatus::Cancelled;

        return response()->json([
            'questions' => $this->questions->latest($session)->map(
                fn (ClassQuestion $question): array => (new ClassQuestionResource($question, $offering, $staff && $writable))->resolve($request),
            ),
            'canAsk' => $writable,
            'canAnswer' => $staff && $writable,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(ClassQuestionRequest $request, Offering $offering, ClassSession $session): JsonResponse
    {
        $saved = $this->questions->save($request->user(), $offering, $session, $request->validated('body'));
        $canAnswer = $this->policy->write($request->user(), $offering, $session, true);

        return response()->json((new ClassQuestionResource($saved, $offering, $canAnswer))->resolve($request), 201)
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(
        ClassQuestionRequest $request,
        Offering $offering,
        ClassSession $session,
        ClassQuestion $question,
    ): JsonResponse {
        $saved = $this->questions->save($request->user(), $offering, $session, $request->validated('answer'), $question);

        return response()->json((new ClassQuestionResource($saved, $offering, true))->resolve($request))
            ->header('Cache-Control', 'private, no-store');
    }
}
