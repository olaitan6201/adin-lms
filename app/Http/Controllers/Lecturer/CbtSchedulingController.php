<?php

namespace App\Http\Controllers\Lecturer;

use App\Enums\Assessment\ItemKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lecturer\CopyLecturerBankRequest;
use App\Http\Requests\Lecturer\StoreLecturerExaminationRequest;
use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Models\User;
use App\Policies\AssessmentItemPolicy;
use App\Services\Assessment\CopyQuestionBank;
use App\Services\Assessment\ScheduleExamination;
use App\Services\Lecturer\CbtDeskPage;
use App\Services\Lecturer\LecturerCbtScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The writes of the scheduling drawer: the blueprint of one unscheduled examination item, the sitting filed
 * on it and the bank copy the New bank door opens with. The course-first lookups the drawer reads are
 * {@see CbtLookupController}. Every write is narrowed to the offerings and courses this lecturer delivers;
 * a record outside that scope is refused as one that does not exist here.
 */
final class CbtSchedulingController extends Controller
{
    public function __construct(
        private readonly LecturerCbtScope $scope,
        private readonly AssessmentItemPolicy $access,
    ) {}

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
     * Open a bank on the questions of one the lecturer already holds. The source bank keeps its own rows,
     * so a sitting built on it is untouched; the copy is what the new paper is named from.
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
        $target = $request->target();
        abort_unless($this->scope->teachesCourse($user, (string) $target->id), 404);
        $bank = $copy->run($source, (string) $target->id, (string) $request->validated('title'));

        return response()->json([
            'bank' => collect($page->banks((string) $bank->course_id))->firstWhere('id', $bank->id),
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

    /** The item the query names; the `exists` rule proved it resolves before this reads it. */
    private function itemName(Request $request): string
    {
        $request->validate(['item' => ['required', 'uuid', 'exists:assessment_items,id']]);

        return (string) $request->input('item');
    }
}
