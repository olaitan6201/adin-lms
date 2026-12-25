<?php

namespace App\Services\Learning;

use App\Enums\Learning\LessonKind;
use App\Http\Requests\Learning\LessonRequest;
use App\Models\Module;
use App\Models\Offering;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LessonWriter
{
    public function __construct(private ModuleQuizLinks $quizzes) {}

    public function save(LessonRequest $request, Offering $offering, ?Module $lesson): void
    {
        DB::transaction(function () use ($request, $offering, $lesson): void {
            Offering::lockForUpdate()->findOrFail($offering->id);
            $modules = Module::where('offering_id', $offering->id);
            $record = $lesson ? (clone $modules)->lockForUpdate()->findOrFail($lesson->id) : new Module;
            ConcurrentEditGuard::refuseStaleWrite($record, $request->expectedRevision(), 'lesson');
            $prior = $request->validated('prerequisite_id', $record->prerequisite_id);
            $position = $request->integer('position');
            if ($prior && ($prior === $record->id || ! (clone $modules)->whereKey($prior)->where('position', '<', $position)->exists())) {
                throw ValidationException::withMessages(['prerequisite_id' => 'Select an earlier lesson in this course.']);
            }
            if ($record->exists && (clone $modules)->where('prerequisite_id', $record->id)->where('position', '<=', $position)->exists()) {
                throw ValidationException::withMessages(['position' => 'Keep this lesson before lessons that require it.']);
            }
            $record->forceFill([
                ...$request->safe()->except(['published', 'kind', 'expected_revision']),
                'offering_id' => $offering->id,
                'opens_at' => $request->date('opens_at')?->utc(),
                'closes_at' => $request->date('closes_at')?->utc(),
                'kind' => $this->kindOf($request, $record)->stored($request->boolean('published')),
                'revision' => ConcurrentEditGuard::nextRevision($record),
                'updated_by' => $request->user()->id,
            ])->save();
            $this->quizzes->sync($record, $record->body);
        }, 3);
    }

    /**
     * The kind this save leaves the lesson as: the desk's choice when it made one, otherwise what the lesson
     * already was. The stored draft prefix is never an input, so publication is the only new answer here.
     */
    private function kindOf(LessonRequest $request, Module $record): LessonKind
    {
        return $request->kind()
            ?? LessonKind::tryFrom(LessonKind::authored($record->kind))
            ?? LessonKind::Chapter;
    }
}
