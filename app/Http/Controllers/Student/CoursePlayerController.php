<?php

namespace App\Http\Controllers\Student;

use App\Models\Offering;
use App\Policies\LearningPolicy;
use App\Services\Learning\LessonCatalogue;
use App\Services\Student\StudentCoursePlayer;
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
            'overview' => route('courses.show', $offering),
            'lessons' => $lessons,
            'player' => $player->build($request, $request->user(), $offering, $enrolment, $lessons),
        ]);
    }
}
