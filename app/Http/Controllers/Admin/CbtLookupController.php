<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Offering;
use App\Services\Assessment\PaperQuestions;
use App\Services\Lookups\CbtSchedulingOptions;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The officer desk's scheduling reads, in the order the drawer's choices depend on each other: the offerings
 * the institution lists, the examination items of one that have no sitting yet, the banks of that course and
 * the questions those banks hold.
 *
 * The officer acts institution-wide, so these narrow by nothing but the reference the drawer named — which is
 * the same list the lecturer desk is shown for an offering it teaches. A reference that names no course answers
 * an empty list rather than the estate.
 */
final class CbtLookupController extends Controller
{
    /** @param  array<string, string>  $query */
    public function offerings(Request $request, ReferenceOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);

        return $this->envelope($options->offerings($this->search($request)));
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
     * beside a mark box. A bank of another course is not a question pool, so the lookup answers without it.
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

    /** The offering the query names, or null when it names none. */
    private function offering(Request $request): ?Offering
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191'], 'offering' => ['nullable', 'uuid']]);
        $offeringId = $this->param($request, 'offering');

        return $offeringId === null
            ? null
            : Offering::with('curriculumCourse:id,course_id')->find($offeringId);
    }

    /**
     * The course a bank lookup answers for. The New bank door names the course it is opening, the schedule
     * drawer names the offering it chose.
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

        if ($named !== null) {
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
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);

        return trim((string) $request->input('q', ''));
    }
}
