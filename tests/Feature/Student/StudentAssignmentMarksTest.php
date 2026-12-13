<?php

namespace Tests\Feature\Student;

use Illuminate\Support\Facades\DB;

/** The released half of the register: the mark a learner may read, the rules an open row still owes. */
final class StudentAssignmentMarksTest extends StudentAssignmentsCase
{
    public function test_only_a_released_mark_and_this_learners_own_file_complete_a_row(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->offeringId('DEMO-CSC101-2026-1');
        $own = $this->enrolmentId($ada, $course);
        $held = $this->set($course, 'Waiting on the marker', ['due_at' => now()->subDays(3), 'closes_at' => now()->subDays(1)]);
        $shown = $this->set($course, 'Released', ['due_at' => now()->subDays(2), 'closes_at' => now()->subDays(1)]);
        $this->send($held, $own, $ada, now()->subDays(4));
        $version = $this->send($shown, $own, $ada, now()->subDays(3), 'set-three.pdf');
        $this->mark($held, $own, 61, null, 'Not for you yet');
        $this->mark($shown, $own, 72, now()->subHour(), 'Clear working');
        $register = $this->register();
        $uploads = array_column($register['submissions'], null, 'title');
        $marks = array_column($register['feedback'], null, 'title');

        $this->assertSame(self::MARK, array_keys($register['feedback'][0]));
        $this->assertSame(['Awaiting feedback', 'Returned'], array_column($register['rows'], 'state'));
        $this->assertSame([null, '72 / 100'], array_column($register['rows'], 'score'));
        $this->assertSame(['Released'], array_column($register['feedback'], 'title'), 'An unreleased comment is never shown here.');
        $this->assertSame('Clear working', $marks['Released']['feedback']);
        $this->assertSame(DB::table('submission_versions')->where('id', $version)->value('receipt'), $uploads['Released']['receipt']);
        $this->assertSame('set-three.pdf', $uploads['Released']['filename']);
        $this->assertSame('1.3 MB', $uploads['Released']['size']);
        $this->attach($version, 'appendix.pdf', 524288);
        $twice = array_column($this->register()['submissions'], null, 'title');
        $this->assertSame('2 files', $twice['Released']['filename'], 'Every file on the version is counted, none is named twice.');
        $this->assertSame('1.8 MB', $twice['Released']['size'], 'The size words come from the summed bytes, never from added strings.');
        $this->assertSame($shown, $marks['Released']['id'], 'Feedback belongs to the assignment, not to one upload.');
        $this->assertSame('72 / 100', $marks['Released']['score'], 'The card repeats the register rows own figure.');
        $this->assertSame('Every assignment here is submitted or its window has closed. A released mark is shown beside the assignment it belongs to.', $register['note']);
        $this->assertStringNotContainsString('assessments/private', json_encode($register, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('object_key', json_encode($register, JSON_THROW_ON_ERROR));
        $this->mark($shown, $this->enrolmentId($this->tunde(), $course), 99, now()->subHour(), 'Their own');
        DB::table('submission_versions')->where('id', $version)->update(['receipt' => null]);
        $after = $this->register();
        $this->assertSame('72 / 100', array_column($after['feedback'], null, 'title')['Released']['score'], 'Another learners mark never appears here.');
        $this->assertNull(array_column($after['submissions'], null, 'title')['Released']['receipt'], 'A withdrawn receipt reads as nothing, never a placeholder.');
    }

    public function test_a_hand_in_with_no_file_still_appears_on_the_card(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->offeringId('DEMO-CSC101-2026-1');
        $own = $this->enrolmentId($ada, $course);
        $written = $this->set($course, 'Typed reflection', ['due_at' => now()->subDays(3), 'closes_at' => now()->subDays(1)]);
        $version = $this->send($written, $own, $ada, now()->subDays(4), null);
        $card = array_column($this->register()['submissions'], null, 'title');

        $this->assertSame(['Typed reflection'], array_keys($card), 'A row the register counts as handed in is never missing from the card.');
        $this->assertSame($version, $card['Typed reflection']['id']);
        $this->assertSame('22 Nov, 12:00', $card['Typed reflection']['submitted']);
        $this->assertNull($card['Typed reflection']['filename'], 'Nothing was uploaded, so no file is named.');
        $this->assertNull($card['Typed reflection']['size'], 'A written answer has no bytes to weigh.');
        $this->assertSame('Awaiting feedback', $card['Typed reflection']['state']);
    }

    public function test_the_rules_card_and_the_note_answer_only_for_open_unsubmitted_rows(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->offeringId('DEMO-CSC101-2026-1');
        $own = $this->enrolmentId($ada, $course);
        $this->set($course, 'Shut', ['due_at' => now()->subDays(2), 'closes_at' => now()->subDays(1)]);
        $this->set($course, 'Opens later', ['opens_at' => now()->addDays(3), 'due_at' => now()->addDays(9)]);
        $sent = $this->set($course, 'Sent', ['due_at' => now()->addDays(4)]);
        $owed = $this->set($course, 'Owed', ['due_at' => now()->addDays(5), 'closes_at' => now()->addDays(7), 'accepted_formats' => '["pdf","txt"]',
            'max_bytes' => 5242880, 'late_policy' => '{"allow":false}', 'editable' => false, 'group_work' => true]);
        $later = $this->set($course, 'Later open', ['due_at' => now()->addDays(8)]);
        $this->send($sent, $own, $ada, now()->subDay());
        $register = $this->register();

        $this->assertSame(self::RULES, array_keys($register['rules']));
        $this->assertSame(['Applied to Owed on DEMO-CSC101', 'PDF, TXT', '5 MB', 'Not accepted', 'Not allowed after the first upload', 'Group'], array_values($register['rules']));
        $this->assertSame(2, $register['outstanding']);
        $this->assertSame('Five assignments across one registered course, two outstanding.', $register['description']);
        $this->assertSame('2 assignments still open for you to submit. A mark and any written feedback appear here once the lecturer releases them.', $register['note']);
        $this->send($owed, $own, $ada, now()->subHour());
        $this->assertSame(['Applied to Later open on DEMO-CSC101', 'PDF, DOCX', '20 MB', 'Accepted, 10% penalty', 'Until 1 Dec, 12:00', 'Individual'], array_values($this->register()['rules']));
        $this->send($later, $own, $ada, now()->subHour());
        $cleared = $this->register();
        $this->assertNull($cleared['rules']);
        $this->assertSame('Five assignments across one registered course, nothing outstanding.', $cleared['description']);
        $this->assertSame('Every assignment here is submitted or its window has closed. A mark and any written feedback appear here once the lecturer releases them.', $cleared['note']);
    }

    public function test_the_feedback_card_keeps_three_released_sentences_and_says_nothing_about_it(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->offeringId('DEMO-CSC101-2026-1');
        $own = $this->enrolmentId($ada, $course);

        foreach (['First', 'Second', 'Third', 'Fourth', 'Silent'] as $step => $title) {
            $held = $this->set($course, $title, ['due_at' => now()->subDays(5 - $step), 'closes_at' => now()->subDay()]);
            $this->send($held, $own, $ada, now()->subDays(6 - $step));
            $this->mark($held, $own, 60, now()->subHour(), $title === 'Silent' ? null : "$title comment");
        }

        $released = $this->register()['feedback'];

        $this->assertSame(['First', 'Second', 'Third'], array_column($released, 'title'), 'The register table stays the door to the fourth.');
        $this->assertNotContains('Silent', array_column($released, 'title'), 'A released figure with no sentence is not feedback prose.');
        $this->assertSame(['First comment', 'Second comment', 'Third comment'], array_column($released, 'feedback'), 'The shipped copy states the sentences, never how many fit.');
    }
}
