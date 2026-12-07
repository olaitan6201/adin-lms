<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Offering;
use App\Services\Assessment\PaperQuestions;
use App\Services\Lecturer\LecturerCbtScope;
use App\Services\Lookups\CbtSchedulingOptions;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The reads the scheduling drawer answers with, in the order its choices depend on each other: the
 * offerings this lecturer delivers, the examination items of one that have no sitting yet, the banks of
 * that course and the questions those banks hold.
 *
 * Every list is narrowed to what the caller teaches, and a reference outside that scope is not an error to
 * print — it is a record that does not exist here, so the lookup answers an empty list instead of the estate.
 */
final class CbtLookupController extends Controller
{
    public function __construct(private readonly LecturerCbtScope $scope) {}

    /** @param  array<string, string>  $query */
    public function offerings(Request $request, ReferenceOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);

        return $this->envelope(
            $options->offerings(trim((string) $request->input('q', '')), $this->scope->offeringIds($request->user())),
        );
    }

    public function items(Request $request, CbtSchedulingOptions $options): JsonResponse
    {
        return $this->envelope($options->items($this->search($request), $this->offering($request)));
    }

    public function banks(Request $request, CbtSchedulingOptions $options): JsonResponse
    {
        $course = $this->course($request);

        return $this->envelope($options->banks($this->search($request), $course['id'], $course['reference']));
    }

    /**
     * The questions the picked banks of the chosen offering's course hold, which is what the drawer lists
     * beside a mark box. A bank of another course, or an offering this lecturer does not teach, is not a
     * question pool.
     */
    public function paper(Request $request, PaperQuestions $questions): JsonResponse
    {
        $request->validate([
            'offering' => ['required', 'uuid'],
            'banks' => ['required', 'array', 'min:1', 'max:200'],
            'banks.*' => ['required', 'uuid'],
        ]);
        $courseId = $this->offering($request)?->curriculumCourse?->course_id;
        $banks = array_map(fn (mixed $id): string => (string) $id, (array) $request->input('banks', []));
        $list = $courseId === null
            ? ['questions' => [], 'truncated' => false]
            : $questions->list((string) $courseId, $banks);

        return response()->json($list)->header('Cache-Control', 'private, no-store');
    }

    /** The offering the query names, or null when it names none or one this lecturer does not teach. */
    private function offering(Request $request): ?Offering
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191'], 'offering' => ['nullable', 'uuid']]);
        $offeringId = $this->param($request, 'offering');

        if ($offeringId === null || ! $this->scope->teaches($request->user(), $offeringId)) {
            return null;
        }

        return Offering::with('curriculumCourse:id,course_id')->find($offeringId);
    }

    /**
     * The course a bank lookup answers for. The New bank door names the course it is opening, the schedule
     * drawer names the offering it chose; either way a reference outside this lecturer's teaching, or
     * absent, answers for nobody's course.
     *
     * @return array{id: string|null, reference: string|null}
     */
    private function course(Request $request): array
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:191'],
            'offering' => ['nullable', 'uuid'],
            'course' => ['nullable', 'uuid'],
        ]);
        $named = $this->param($request, 'course');

        if ($named !== null && $this->scope->teachesCourse($request->user(), $named)) {
            return ['id' => $named, 'reference' => Course::whereKey($named)->value('code')];
        }

        $offering = $this->offering($request);
        $courseId = $offering?->curriculumCourse?->course_id;

        return [
            'id' => $courseId === null ? null : (string) $courseId,
            'reference' => $offering?->external_offering_id,
        ];
    }

    /** The query parameter when it names a record, null when the drawer has not chosen one yet. */
    private function param(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** @param  list<array{value: string, label: string, description: string|null}>  $options */
    private function envelope(array $options): JsonResponse
    {
        return response()->json(['options' => $options])->header('Cache-Control', 'private, no-store');
    }

    private function search(Request $request): string
    {
        return trim((string) $request->input('q', ''));
    }
}
