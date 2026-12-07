<?php

namespace Tests\Feature\Student;

use App\Models\Student;
use App\Models\User;

/** The learner's assignment register: their own window, upload, receipt and released mark, nothing else. */
final class StudentAssignmentsTest extends StudentAssignmentsCase
{
    public function test_the_register_is_for_learners_only_and_lists_just_their_own_courses(): void
    {
        $this->get(route('student.assignments'))->assertRedirect(route('login'));

        foreach (['lecturer', 'officer'] as $login) {
            $this->loginAs($login);
            $this->get(route('student.assignments'))->assertForbidden();
        }

        $plain = User::factory()->create();
        $this->actingAs($plain)->withSession(['security.mfa_user' => $plain->id]);
        $this->get(route('student.assignments'))->assertForbidden();
        $this->loginAs('ada');
        $headers = $this->get(route('student.assignments'))->assertOk()->headers;
        $this->assertStringContainsString('private', (string) $headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $headers->get('Cache-Control'));
        $this->set($this->offeringId('DEMO-CSC101-2026-1'), 'Trial balance', ['due_at' => now()->addDays(2), 'accepted_formats' => '[]']);
        $this->set($this->offeringId('DEMO-CSC102-2026-1'), 'Pointer drills', ['due_at' => now()->addDays(4)]);
        $this->set($this->offeringId('DEMO-CSC101-2026-2'), 'Draft-course set');
        $register = $this->register();

        $this->assertSame(self::PROPS, array_keys($register));
        $this->assertSame(self::ROW, array_keys($register['rows'][0]));
        $this->assertSame(['Trial balance', 'Pointer drills'], array_column($register['rows'], 'title'));
        $this->assertSame(['DEMO-CSC101', 'DEMO-CSC102'], array_column($register['rows'], 'code'));
        $this->assertSame('Two assignments across two registered courses, two outstanding.', $register['description']);
        $this->assertSame('2 outstanding', $register['outstandingLabel']);
        $this->assertSame(self::RULES, array_keys($register['rules']));
        $this->assertSame('None recorded', $register['rules']['formats'], 'An assignment that lists no format accepts no file (SubmissionIntake).');
        $this->assertSame(route('insights.calendar', [], false), $register['calendarHref']);
        $this->get($register['calendarHref'])->assertOk();
        $this->assertStringNotContainsString('Draft-course set', json_encode($register, JSON_THROW_ON_ERROR));
        $this->get($register['rows'][0]['href'])->assertOk();
        $this->loginAs('tunde');
        $this->assertSame(['Trial balance'], array_column($this->register()['rows'], 'title'));
    }

    public function test_the_window_word_and_this_learners_upload_name_every_row(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->offeringId('DEMO-CSC101-2026-1');
        $own = $this->enrolmentId($ada, $course);
        $this->set($course, 'Shut', ['due_at' => now()->subDays(4), 'closes_at' => now()->subDays(2)]);
        $marking = $this->set($course, 'Marking now', ['due_at' => now()->subDays(3), 'closes_at' => now()->subDays(1)]);
        $late = $this->set($course, 'Sent late', ['due_at' => now()->subDay(), 'closes_at' => now()->addDays(2)]);
        $this->set($course, 'Due tomorrow', ['due_at' => now()->addDay(), 'closes_at' => now()->addDays(2)]);
        $sent = $this->set($course, 'On time', ['due_at' => now()->addDays(2), 'closes_at' => now()->addDays(4)]);
        $rival = $this->set($course, 'Rivals upload', ['due_at' => now()->addDays(3)]);
        $this->set($course, 'Plenty of time', ['due_at' => now()->addDays(8), 'closes_at' => now()->addDays(10)]);
        $this->set($course, 'Opens later', ['opens_at' => now()->addDays(3), 'due_at' => now()->addDays(9)]);
        $markingSent = $this->send($marking, $own, $ada, now()->subDays(4));
        $lateSent = $this->send($late, $own, $ada, now());
        $onTimeSent = $this->send($sent, $own, $ada, now()->subDays(5));
        $this->send($rival, $this->enrolmentId($this->tunde(), $course), $this->tunde(), now()->subHour());
        $register = $this->register();
        $uploads = array_column($register['submissions'], null, 'title');

        $this->assertSame(self::UPLOAD, array_keys($register['submissions'][0]));
        $this->assertSame(self::ROW, array_keys($register['rows'][0]));
        $this->assertSame(['Closed', 'Awaiting feedback', 'Late', 'Not submitted', 'Submitted', 'Not submitted', 'Not started', 'Opens 29 Nov'], array_column($register['rows'], 'state'));
        $this->assertSame(['rose', 'sky', 'rose', 'amber', 'sky', 'amber', 'slate', 'slate'], array_column($register['rows'], 'tone'));
        $this->assertSame(['View', 'View submission', 'View submission', 'Submit', 'View submission', 'Submit', 'Submit', null], array_column($register['rows'], 'actionLabel'));
        $this->assertSame([$lateSent, $markingSent, $onTimeSent], array_column($register['submissions'], 'id'), 'Newest hand-in first, keyed by the version itself.');
        $this->assertSame(['Sent late', 'Marking now', 'On time'], array_keys($uploads), 'A cohort-mates upload is never this learners submitted work.');
        $this->assertSame(['Late', 'Awaiting feedback', 'Submitted'], array_column($uploads, 'state'));
        $this->assertSame(['rose', 'sky', 'sky'], array_column($uploads, 'tone'), 'The card repeats the register row, never its own word.');
        $this->assertSame(['26 Nov, 12:00', '22 Nov, 12:00', '21 Nov, 12:00'], array_column($uploads, 'submitted'));
        $this->assertSame('27 Nov, 12:00', $register['rows'][3]['due']);
        $this->assertNull($register['rows'][7]['href'], 'An assignment that has not opened offers no link to upload to.');
        $this->assertNull($register['rows'][7]['actionLabel']);
    }

    public function test_a_learner_with_nothing_registered_reads_an_honest_empty_register(): void
    {
        $this->travelTo(self::NOON);
        $learner = Student::factory()->create();
        $this->actingAs($learner->user)->withSession(['security.mfa_user' => $learner->user->id]);
        $register = $this->register();

        $this->assertSame(self::PROPS, array_keys($register));
        $this->assertSame('No assignment has been set on the courses you are registered for yet.', $register['description']);
        $this->assertSame([], $register['rows']);
        $this->assertSame(0, $register['outstanding']);
        $this->assertSame('0 outstanding', $register['outstandingLabel']);
        $this->assertNull($register['rules']);
        $this->assertSame([], $register['submissions']);
        $this->assertSame([], $register['feedback']);
        $this->assertSame(route('insights.calendar', [], false), $register['calendarHref']);
        $this->assertSame('Assignments appear here as soon as a lecturer sets one on a course you are registered for.', $register['note']);
    }
}
