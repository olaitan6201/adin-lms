<?php

namespace Tests\Feature\Student;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The learner's exam hall entry list: the papers this seat may sit, stated only as its own window, count and next action. */
final class StudentExamsTest extends StudentExamHallCase
{
    public function test_the_hall_is_a_learner_door_that_no_shared_cache_may_hold(): void
    {
        $this->get(route('student.exams'))->assertRedirect(route('login'));

        foreach (['lecturer', 'officer'] as $login) {
            $this->loginAs($login);
            $this->get(route('student.exams'))->assertForbidden();
        }

        $plain = User::factory()->create();
        $this->actingAs($plain)->withSession(['security.mfa_user' => $plain->id]);
        $this->get(route('student.exams'))->assertForbidden();
        $this->loginAs('ada');
        $response = $this->get(route('student.exams'))->assertOk();
        $cache = (string) $response->headers->get('Cache-Control');
        $this->assertSame('Student/Exams', (string) $response->viewData('page')['component']);
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('no-store', $cache);
        $props = $this->data(route('student.exams'));
        $this->assertSame(['exams'], array_values(array_diff(array_keys($props), self::SHARED)));
        $this->assertSame([], array_intersect(self::SIBLINGS, array_keys($props)));
        $this->assertSame(self::HALL, array_keys($props['exams']));
    }

    public function test_only_papers_on_published_registered_offerings_reach_the_hall(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $first = $this->offeringId('DEMO-CSC101-2026-1');
        $second = $this->offeringId('DEMO-CSC102-2026-1');
        $draft = $this->offeringId('DEMO-CSC101-2026-2');
        $midterm = $this->sit($first, 'Mid-term', ['closes_at' => now()->addDays(3)]);
        $this->sit($second, 'Finals', ['opens_at' => now()->addDays(2), 'closes_at' => now()->addDays(9)]);
        $this->sit($draft, 'Draft-course paper');
        $this->enrol($ada, $draft);
        $this->assertSame(['Mid-term', 'Finals'], array_column($this->hall()['rows'], 'title'), 'An unapproved offering publishes a paper to nobody.');

        $rival = $this->loginAs('tunde');
        $theirs = $this->sat($midterm, $this->enrolmentId($rival, $first), 1, sent: false);
        $this->assertSame($theirs, $this->row('Mid-term')['attempt_id']);
        $this->assertSame(['Mid-term'], array_column($this->hall()['rows'], 'title'), 'A withdrawn seat loses its course paper with it.');
        $this->loginAs('ada');
        $hall = $this->hall();
        $this->assertSame([null, null], array_column($hall['rows'], 'attempt_id'), "Another learner's sitting is never this learner's row.");
        $this->assertStringNotContainsString($theirs, (string) json_encode($hall, JSON_THROW_ON_ERROR));
        $this->get(route('assessment.paper', $theirs, false))->assertNotFound();
        DB::table('enrolments')->where('id', $this->enrolmentId($ada, $first))->update(['status' => 'withdrawn']);
        $this->loginAs('ada');
        $this->assertSame(['Finals'], array_column($this->hall()['rows'], 'title'), 'A withdrawal revokes the row, not merely the control.');
        $stranger = Student::factory()->create();
        $this->actingAs($stranger->user)->withSession(['security.mfa_user' => $stranger->user->id]);
        $this->assertSame([], $this->hall()['rows']);
    }

    public function test_a_row_is_the_frozen_contract_in_the_declared_key_order(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->offeringId('DEMO-CSC101-2026-1');
        $exam = $this->sit($course, 'Mid-term', ['closes_at' => now()->addDays(3)]);
        $attempt = $this->sat($exam, $this->enrolmentId($ada, $course), 1);
        $hall = $this->hall();
        $row = $hall['rows'][0];

        $this->assertSame(self::HALL, array_keys($hall));
        $this->assertSame(self::ROW, array_keys($row));
        $this->assertSame(self::COUNTS, array_keys($row['attempts']));
        $this->assertSame($exam, $row['id'], 'The row names the paper, so the start post can be aimed at it.');
        $this->assertSame(['Mid-term', 'DEMO-CSC101'], [$row['title'], $row['course_code']]);
        $this->assertSame(['2026-11-26T11:00:00+00:00', '2026-11-29T12:00:00+00:00'], [$row['opens_at'], $row['closes_at']]);
        $this->assertSame([1, 0, 1], array_values($row['attempts']));
        $this->assertSame(['submitted', 'Submitted', 'emerald', $attempt], [$row['state'], $row['state_label'], $row['tone'], $row['attempt_id']]);
        $this->assertSame(route('assessment.paper', $attempt, false), $row['href']);
        $this->assertNull($row['start_url']);
    }

    public function test_a_learner_with_no_papers_reads_the_honest_empty_hall(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $hall = $this->hall();

        $this->assertSame(self::HALL, array_keys($hall));
        $this->assertSame([], $hall['rows']);
        $this->assertSame('No paper has been scheduled on the courses you are registered for yet.', $hall['description']);
        $stranger = Student::factory()->create();
        $this->actingAs($stranger->user)->withSession(['security.mfa_user' => $stranger->user->id]);
        $empty = $this->hall();

        $this->assertSame([], $empty['rows']);
        $this->assertSame('No paper has been scheduled on the courses you are registered for yet.', $empty['description']);
        $this->assertMatchesRegularExpression('/^[^0-9]*$/', $empty['description'], 'An empty hall states no figure at all.');
    }

    public function test_the_description_counts_the_rows_it_is_stated_over(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $first = $this->offeringId('DEMO-CSC101-2026-1');
        $second = $this->offeringId('DEMO-CSC102-2026-1');
        $live = $this->sit($first, 'Live sitting', ['closes_at' => now()->addDays(2)]);
        $open = $this->sit($first, 'Mid-term', ['closes_at' => now()->addDays(3)]);
        $this->sit($second, 'Finals', ['opens_at' => now()->addDays(4), 'closes_at' => now()->addDays(5)]);
        $attempt = $this->sat($live, $this->enrolmentId($ada, $first), 1, sent: false);
        $hall = $this->hall();

        $this->assertSame([$open, $live], [$this->row('Mid-term')['id'], $this->row('Live sitting')['id']]);
        $this->assertCount(3, $hall['rows']);
        $this->assertSame(2, count(array_unique(array_column($hall['rows'], 'course_code'))));
        $this->assertSame(2, $this->actionable($hall['rows']));
        $this->assertSame('Three papers across two registered courses, two open now.', $hall['description']);
        DB::table('examination_attempts')->where('id', $attempt)->update(['submitted_at' => now(), 'state' => 'submitted']);
        DB::table('examinations')->where('id', $open)->update(['closes_at' => now()->subHour()]);
        $closed = $this->hall();

        $this->assertSame(['upcoming', 'submitted', 'closed'], array_column($closed['rows'], 'state'));
        $this->assertSame(0, $this->actionable($closed['rows']));
        $this->assertSame('Three papers across two registered courses, nothing open right now.', $closed['description']);
        DB::table('enrolments')->where('id', $this->enrolmentId($ada, $second))->update(['status' => 'withdrawn']);
        $single = $this->hall();

        $this->assertCount(2, $single['rows']);
        $this->assertSame(1, count(array_unique(array_column($single['rows'], 'course_code'))));
        $this->assertSame('Two papers across one registered course, nothing open right now.', $single['description']);
    }
}
