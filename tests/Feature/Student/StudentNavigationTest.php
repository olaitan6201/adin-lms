<?php

namespace Tests\Feature\Student;

use App\Services\Academics\AcademicNavigation;

/**
 * The learner rail is built from the authorised links, so the navigation service is the only gate.
 */
final class StudentNavigationTest extends StudentOverviewCase
{
    private const LEARNER_LINKS = ['/student/overview', '/student/courses', '/student/assignments',
        '/student/exams', '/student/results', '/student/downloads', '/student/communication'];

    public function test_a_registered_learner_is_offered_every_learner_screen_the_app_serves(): void
    {
        $this->loginAs('ada');
        $hrefs = collect(app(AcademicNavigation::class)->forUser(auth()->user()->fresh()))
            ->pluck('href');

        $this->assertEqualsCanonicalizing(self::LEARNER_LINKS, $hrefs->intersect(self::LEARNER_LINKS)->values()->all());
    }

    public function test_the_learner_rail_never_opens_for_an_account_without_a_student_profile(): void
    {
        foreach (['lecturer', 'officer'] as $login) {
            $this->loginAs($login);
            $hrefs = collect(app(AcademicNavigation::class)->forUser(auth()->user()->fresh()))
                ->pluck('href');

            $this->assertSame([], $hrefs->intersect(self::LEARNER_LINKS)->all());
        }
    }
}
