<?php

namespace App\Http\Controllers\Learning;

use App\Enums\Learning\LessonKind;
use App\Http\Requests\Learning\LessonRequest;
use App\Http\Requests\Learning\OrderActivitiesRequest;
use App\Models\Module;
use App\Models\Offering;
use App\Policies\LearningPolicy;
use App\Services\Learning\CourseAssessments;
use App\Services\Learning\CourseOutline;
use App\Services\Learning\LessonCatalogue;
use App\Services\Learning\LessonCompletion;
use App\Services\Learning\LessonWriter;
use App\Services\Student\StudentCoursePlayer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ContentController
{
    public function index(
        Request $request,
        Offering $offering,
        LearningPolicy $policy,
        LessonCatalogue $catalogue,
        CourseAssessments $assessments,
        StudentCoursePlayer $player,
    ): Response {
        $staff = $policy->audience($request->user(), $offering);
        $preview = $staff && $request->boolean('preview');
        $authoring = $staff && ! $preview;
        $enrolment = $policy->enrolment($request->user()->id, $offering);
        $lessons = $preview && ! $policy->published($offering) ? [] : $catalogue->lessons(
            $offering,
            $authoring,
            $enrolment,
        );

        // A learner gets the player at the URL the app already owns for course content; the desk keeps this
        // render for the staff and staff-preview branches it was written for.
        if (! $staff) {
            return Inertia::render('Student/CoursePlayer', [
                'base' => route('learning.index', $offering),
                'title' => $offering->curriculumCourse?->title ?? $offering->external_offering_id,
                'overview' => route('courses.show', $offering),
                'lessons' => $lessons,
                'player' => $player->build($request, $request->user(), $offering, $enrolment, $lessons),
            ]);
        }

        return Inertia::render('Learning/Content', [
            'base' => route('learning.index', $offering),
            'title' => $offering->curriculumCourse?->title ?? $offering->external_offering_id,
            'overview' => route('courses.show', $offering),
            'staff' => $authoring,
            'preview' => $preview,
            'canTeach' => $staff,
            'startOverview' => $authoring && $request->query('compose') === 'overview',
            'quizzes' => $authoring ? $assessments->rows($offering, true, null)->where('type', 'Quiz')
                ->values()->map(fn ($row) => ['id' => "/courses/{$offering->id}/learning#item-{$row['id']}", 'title' => $row['title']]) : [],
            'lessonKinds' => array_column(LessonKind::cases(), 'value'),
            'lessons' => $lessons,
        ]);
    }

    public function save(
        LessonRequest $request,
        Offering $offering,
        LessonWriter $writer,
        ?Module $lesson = null,
    ): RedirectResponse {
        $writer->save($request, $offering, $lesson);

        return to_route('learning.index', $offering);
    }

    public function order(OrderActivitiesRequest $request, Offering $offering, CourseOutline $outline): RedirectResponse
    {
        $outline->reorder($offering, $request->user(), $request->validated('activities'));

        return to_route('courses.show', $offering);
    }

    public function complete(
        Request $request,
        Offering $offering,
        Module $lesson,
        LearningPolicy $policy,
        LessonCompletion $completion,
    ): RedirectResponse {
        abort_unless($lesson->offering_id === $offering->id, 404);
        $completion->complete($policy->enrolment($request->user()->id, $offering)?->id, $lesson);

        return to_route('learning.index', $offering);
    }
}
