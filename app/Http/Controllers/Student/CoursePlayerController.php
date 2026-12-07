<?php

namespace App\Http\Controllers\Student;

use App\Models\Module;
use App\Models\Offering;
use App\Policies\LearningPolicy;
use App\Services\Learning\LessonCatalogue;
use App\Services\Learning\LessonCompletion;
use App\Services\Student\StudentCoursePlayer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The learner's course player, at the URL the learner area owns. The authoring desk keeps its own render
 * at /courses/{offering}/learning, so none of the staff props can reach a learner through this screen.
 */
final class CoursePlayerController
{
    public function __invoke(
        Request $request,
        Offering $offering,
        LearningPolicy $policy,
        LessonCatalogue $catalogue,
        StudentCoursePlayer $player,
    ): Response {
        $enrolment = $policy->enrolment($request->user()->id, $offering);
        abort_unless($enrolment !== null && $policy->published($offering), 404);
        $lessons = $catalogue->lessons($offering, false, $enrolment);

        return Inertia::render('Student/CoursePlayer', [
            'base' => route('student.courses.play', $offering),
            'title' => $offering->curriculumCourse?->title ?? $offering->external_offering_id,
            'overview' => route('student.courses.play', $offering),
            'lessons' => $lessons,
            'player' => $player->build($request, $request->user(), $offering, $enrolment, $lessons),
        ]);
    }

    /**
     * The one write on the learner's own URL: the desk records the same progress through
     * {@see LessonCompletion}, and this seam returns the learner to the lesson they were reading rather
     * than to the top of the course.
     */
    public function complete(
        Request $request,
        Offering $offering,
        Module $lesson,
        LearningPolicy $policy,
        LessonCompletion $completion,
    ): RedirectResponse {
        $enrolment = $policy->enrolment($request->user()->id, $offering);
        abort_unless($enrolment !== null && $lesson->offering_id === $offering->id, 404);
        $completion->complete($enrolment->id, $lesson);

        return to_route('student.courses.play', array_filter(
            ['offering' => $offering->id, 'lesson' => $lesson->id], is_string(...),
        ));
    }
}
