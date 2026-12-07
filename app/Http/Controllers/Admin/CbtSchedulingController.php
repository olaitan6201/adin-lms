<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Assessment\ItemKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CopyBankDeskRequest;
use App\Http\Requests\Admin\StoreExaminationDeskRequest;
use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Policies\AssessmentItemPolicy;
use App\Services\Admin\CbtDeskPage;
use App\Services\Assessment\CopyQuestionBank;
use App\Services\Assessment\ScheduleExamination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The writes of the officer desk's scheduling drawer: the blueprint of one unscheduled examination item, the
 * sitting filed on it and the bank copy the New bank door opens with. The course and paper lookups the drawer
 * reads are {@see CbtLookupController}.
 *
 * The officer acts for the institution, so an item is schedulable when the examination permission reaches it and
 * no sitting has taken it yet; the same paper rules the lecturer desk is held to are applied by the request.
 */
final class CbtSchedulingController extends Controller
{
    public function blueprint(Request $request, CbtDeskPage $page): JsonResponse
    {
        $item = $this->schedulable($this->itemName($request));

        return response()->json($page->blueprint($item))->header('Cache-Control', 'private, no-store');
    }

    /**
     * Open a bank on the questions of one the desk already holds. The source bank keeps its own rows, so a
     * sitting built on it is untouched; the copy is what the new paper is named from.
     */
    public function copyBank(
        CopyBankDeskRequest $request,
        CopyQuestionBank $copy,
        CbtDeskPage $page,
    ): JsonResponse {
        $source = $request->source();
        $target = $request->target();
        $bank = $copy->run($source, (string) $target->id, (string) $request->validated('title'));

        return response()->json([
            'bank' => collect($page->banks((string) $bank->course_id))->firstWhere('id', $bank->id),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function storeExamination(
        StoreExaminationDeskRequest $request,
        AssessmentItemPolicy $access,
        ScheduleExamination $action,
    ): RedirectResponse {
        $item = $this->schedulable((string) $request->validated('item'));
        abort_unless($access->administers($request->user(), $item), 403);
        $action->run($item, $request->sitting(), $request->user());

        return to_route('admin.cbt');
    }

    /**
     * An examination item no sitting has taken yet, which is the only item the desk is allowed to schedule.
     * The institution's examination gate already wrapped the group.
     */
    private function schedulable(string $itemId): AssessmentItem
    {
        $item = AssessmentItem::findOrFail($itemId);
        $available = $item->kind === ItemKind::Exam && ! Examination::where('item_id', $item->id)->exists();
        abort_unless($available, 404);

        return $item;
    }

    /** The item the query names. */
    private function itemName(Request $request): string
    {
        $request->validate(['item' => ['required', 'uuid', 'exists:assessment_items,id']]);

        return (string) $request->input('item');
    }
}
