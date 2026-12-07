<?php

namespace App\Http\Controllers\Lecturer;

use App\Enums\Assessment\ItemKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lecturer\CopyLecturerBankRequest;
use App\Http\Requests\Lecturer\CopyLecturerExaminationConfigRequest;
use App\Http\Requests\Lecturer\StoreLecturerExaminationRequest;
use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Models\Offering;
use App\Models\User;
use App\Policies\AssessmentItemPolicy;
use App\Services\Assessment\ScheduleExamination;
use App\Services\Lecturer\CbtDeskPage;
use App\Services\Lecturer\CopyQuestionBank;
use App\Services\Lecturer\LecturerCbtScope;
use App\Services\Lookups\CbtSchedulingOptions;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Scheduling a sitting from the lecturer desk: the offering-first lookups the drawer answers with, the
 * blueprint of one unscheduled examination item, the schedule write and the two reuse actions that copy
 * a bank or a previous sitting's configuration. Every read and write is narrowed to the offerings this
 * lecturer delivers; a record outside that scope is refused as one that does not exist here.
 */
final class CbtSchedulingController extends Controller
{
    public function __construct(
        private readonly LecturerCbtScope $scope,
        private readonly AssessmentItemPolicy $access,
    ) {}

    public function offerings(Request $request, ReferenceOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);

        return $this->envelope(
            $options->offerings(trim((string) $request->input('q', '')), $this->scope->offeringIds($request->user())),
        );
    }

    public function items(Request $request, CbtSchedulingOptions $options): JsonResponse
    {
        $offering = $this->chosen($request);

        return $this->envelope($options->items($this->search($request), $offering));
    }

    public function banks(Request $request, CbtSchedulingOptions $options): JsonResponse
    {
        $offering = $this->chosen($request);

        return $this->envelope($options->banks($this->search($request), $offering));
    }

    public function blueprint(Request $request, CbtDeskPage $page): JsonResponse
    {
        $item = $this->schedulable($request->user(), $this->itemName($request));

        return response()->json($page->blueprint($item))->header('Cache-Control', 'private, no-store');
    }

    public function storeExamination(
        StoreLecturerExaminationRequest $request,
        ScheduleExamination $action,
    ): RedirectResponse {
        $item = $this->schedulable($request->user(), (string) $request->validated('item'));
        abort_unless($this->access->administers($request->user(), $item), 403);
        $action->run($item, $request->sitting(), $request->user());

        return to_route('lecturer.cbt');
    }

    /**
     * Reuse last semester's paper: the source bank's questions are filed into a new bank on the target
     * offering's course. Both courses have to be taught by this lecturer.
     */
    public function copyBank(
        CopyLecturerBankRequest $request,
        CopyQuestionBank $copy,
        CbtDeskPage $page,
    ): JsonResponse {
        $user = $request->user();
        $source = $request->source();
        abort_unless($this->scope->teachesBank($user, $source), 404);
        abort_unless($this->access->readsBank($user, $source), 403);
        $offering = $request->target();
        abort_unless($this->scope->teaches($user, (string) $offering->id), 404);
        $bank = $copy->run($source, $this->courseOf($offering), (string) $request->validated('title'));
        $course = (string) $bank->course_id;

        return response()->json([
            'bank' => collect($page->banks($course))->firstWhere('id', $bank->id),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * The previous sitting's timing and shuffle choices, offered back for an unscheduled item. The paper,
     * its slots and any attempt data stay with the old sitting.
     */
    public function copyConfig(CopyLecturerExaminationConfigRequest $request): JsonResponse
    {
        $user = $request->user();
        $previous = $request->previous();
        abort_unless($this->scope->teachesSitting($user, $previous), 404);
        $item = $this->schedulable($user, $request->itemId());

        return response()->json([
            'item' => $item->id,
            'window_seconds' => $previous->closes_at->getTimestamp() - $previous->opens_at->getTimestamp(),
            'duration_seconds' => $previous->duration_seconds,
            'shuffle_choices' => (bool) $previous->shuffle_options,
            'shuffle_questions' => (bool) $previous->shuffle_questions,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * An examination item this lecturer's offering owns and that no sitting has taken yet, which is the
     * only item the desk is allowed to schedule.
     */
    private function schedulable(User $user, string $itemId): AssessmentItem
    {
        $item = AssessmentItem::with('gradebook:id,offering_id')->findOrFail($itemId);
        $offeringId = $item->gradebook?->offering_id;
        $available = $item->kind === ItemKind::Exam
            && $offeringId !== null
            && $this->scope->teaches($user, (string) $offeringId)
            && ! Examination::where('item_id', $item->id)->exists();
        abort_unless($available, 404);

        return $item;
    }

    /** The offering the drawer chose, or null when it named none or one this lecturer does not teach. */
    private function chosen(Request $request): ?Offering
    {
        $chosen = $request->validate(['q' => ['nullable', 'string', 'max:191'], 'offering' => ['nullable', 'uuid']]);
        $offeringId = $chosen['offering'] ?? null;

        if ($offeringId === null || ! $this->scope->teaches($request->user(), (string) $offeringId)) {
            return null;
        }

        return Offering::with('curriculumCourse:id,course_id')->find((string) $offeringId);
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

    private function itemName(Request $request): string
    {
        $request->validate(['item' => ['required', 'uuid', 'exists:assessment_items,id']]);

        return (string) $request->input('item');
    }

    private function courseOf(Offering $offering): string
    {
        return $offering->curriculumCourse?->course_id ?? abort(422, 'Offering needs a curriculum course.');
    }
}
