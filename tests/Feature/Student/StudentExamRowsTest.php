<?php

namespace Tests\Feature\Student;

/** What a hall row is allowed to say: the accommodation's own window, the next action, and nothing else. */
final class StudentExamRowsTest extends StudentExamHallCase
{
    public function test_the_window_and_cap_the_hall_states_are_the_ones_the_accommodation_approved(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->offeringId('DEMO-CSC101-2026-1');
        $seat = $this->enrolmentId($ada, $course);
        $exam = $this->sit($course, 'Mid-term', ['opens_at' => now()->addDay(), 'closes_at' => now()->addDays(2), 'max_attempts' => 1]);
        $before = $this->row('Mid-term');

        $this->assertSame(['2026-11-27T12:00:00+00:00', '2026-11-28T12:00:00+00:00'], [$before['opens_at'], $before['closes_at']]);
        $this->assertSame(['upcoming', 'Opens 27 Nov', 'slate', '1 of 1 left'], [$before['state'], $before['state_label'], $before['tone'], $before['attempts']]);
        $this->grant($exam, $seat, ['opens_at' => now()->subHours(6)->toIso8601String(), 'closes_at' => now()->addDays(6)->toIso8601String(), 'max_attempts' => 3]);
        $granted = $this->row('Mid-term');

        $this->assertSame(['2026-11-26T06:00:00+00:00', '2026-12-02T12:00:00+00:00'], [$granted['opens_at'], $granted['closes_at']], 'The override window, not the examination column, is what the learner is told.');
        $this->assertSame(['open', 'Open now', 'amber'], [$granted['state'], $granted['state_label'], $granted['tone']]);
        $this->assertSame('3 of 3 left', $granted['attempts']);
        $this->assertSame(route('assessment.start', $exam, false), $granted['start_url'], 'The override opened the paper, so the hall offers the start the server will honour.');
        $this->grant($exam, $this->enrolmentId($this->loginAs('tunde'), $course), ['max_attempts' => 9]);
        $this->assertSame('9 of 9 left', $this->row('Mid-term')['attempts'], 'The other seat reads its own override.');
        $this->loginAs('ada');
        $this->assertSame('3 of 3 left', $this->row('Mid-term')['attempts'], "An override written for another enrolment is not this learner's cap.");

        foreach ([1, 2, 3] as $ordinal) {
            $this->sat($exam, $seat, $ordinal);
        }

        $this->grant($exam, $seat, ['opens_at' => now()->subHours(6)->toIso8601String(), 'closes_at' => now()->addDays(6)->toIso8601String(), 'max_attempts' => 1]);
        $tight = $this->row('Mid-term');
        $this->assertSame('0 of 1 left', $tight['attempts'], 'A tighter cap cannot hand back a spent attempt, nor count below zero.');
        $this->assertSame('submitted', $tight['state']);
        $this->grant($exam, $seat, []);
        $rewound = $this->row('Mid-term');
        $this->assertSame(['2026-11-27T12:00:00+00:00', '0 of 1 left'], [$rewound['opens_at'], $rewound['attempts']], 'A withdrawn override falls back to the paper, never to nothing.');
    }

    public function test_the_hall_wears_the_five_stage_words_in_the_order_the_learner_acts_on_them(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $first = $this->offeringId('DEMO-CSC101-2026-1');
        $second = $this->offeringId('DEMO-CSC102-2026-1');
        $live = $this->sit($first, 'Live sitting', ['closes_at' => now()->addDays(2)]);
        $this->sit($first, 'Closes Friday', ['closes_at' => now()->addDay()]);
        $this->sit($first, 'Closes next week', ['closes_at' => now()->addDays(5)]);
        $this->sit($second, 'Opens in a week', ['opens_at' => now()->addDays(7), 'closes_at' => now()->addDays(8)]);
        $this->sit($second, 'Opens in a month', ['opens_at' => now()->addDays(30), 'closes_at' => now()->addDays(31)]);
        $spent = $this->sit($second, 'Spent paper', ['opens_at' => now()->subDays(2), 'closes_at' => now()->subDay()]);
        $this->sit($second, 'Missed paper', ['opens_at' => now()->subMonths(2), 'closes_at' => now()->subMonth()]);
        $this->sat($live, $this->enrolmentId($ada, $first), 1, sent: false);
        $this->sat($spent, $this->enrolmentId($ada, $second), 1);
        $rows = $this->hall()['rows'];

        $this->assertSame(['Live sitting', 'Closes Friday', 'Closes next week', 'Opens in a week', 'Opens in a month', 'Spent paper', 'Missed paper'], array_column($rows, 'title'), 'What to act on comes first, then what is coming, then history, each sooner deadline first.');
        $this->assertSame(['in_progress', 'open', 'open', 'upcoming', 'upcoming', 'submitted', 'closed'], array_column($rows, 'state'));
        $this->assertSame(['In progress', 'Open now', 'Open now', 'Opens 3 Dec', 'Opens 26 Dec', 'Submitted', 'Closed'], array_column($rows, 'state_label'));
        $this->assertSame(['sky', 'amber', 'amber', 'slate', 'slate', 'emerald', 'slate'], array_column($rows, 'tone'));
        $this->assertSame(['attempt 1 of 1', '1 of 1 left', '1 of 1 left', '1 of 1 left', '1 of 1 left', '0 of 1 left', '1 of 1 left'], array_column($rows, 'attempts'),
            'A sitting paper states the attempt in hand; every other row states what remains.');
    }

    public function test_the_hall_offers_only_a_control_the_server_would_actually_accept(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->offeringId('DEMO-CSC101-2026-1');
        $seat = $this->enrolmentId($ada, $course);
        $live = $this->sit($course, 'Live sitting', ['closes_at' => now()->addDays(2)]);
        $fresh = $this->sit($course, 'Fresh paper', ['closes_at' => now()->addDays(3)]);
        $spent = $this->sit($course, 'Spent paper', ['closes_at' => now()->addDays(4), 'max_attempts' => 2]);
        $this->sit($course, 'No attempts allowed', ['closes_at' => now()->addDays(5), 'max_attempts' => 0]);
        $this->sit($course, 'Opens later', ['opens_at' => now()->addDays(4), 'closes_at' => now()->addDays(6)]);
        $shut = $this->sit($course, 'Sent and shut', ['opens_at' => now()->subDays(4), 'closes_at' => now()->subDay()]);
        $sitting = $this->sat($live, $seat, 1, sent: false);
        $this->sat($spent, $seat, 1);
        $last = $this->sat($spent, $seat, 2);
        $read = $this->sat($shut, $seat, 1);
        $rows = array_column($this->hall()['rows'], null, 'title');

        $this->assertSame(route('assessment.start', $fresh, false), $rows['Fresh paper']['start_url'], 'An open window, an attempt left and nothing in flight is the only row that may start.');
        $this->assertSame([null, null, null, null, null], [
            $rows['Live sitting']['start_url'],
            $rows['Spent paper']['start_url'],
            $rows['No attempts allowed']['start_url'],
            $rows['Opens later']['start_url'],
            $rows['Sent and shut']['start_url'],
        ], 'Nothing the server would refuse is offered, not even as a disabled control.');
        $this->assertSame('closed', $rows['No attempts allowed']['state'], 'A cap of zero reads as history, never as a paper waiting to be sat.');
        $this->assertSame(route('assessment.paper', $sitting, false), $rows['Live sitting']['href'], 'An unsent attempt is resumed, never redrawn.');
        $this->assertSame(route('assessment.paper', $last, false), $rows['Spent paper']['href'], 'The newest attempt is the one the paper reads back.');
        $this->assertSame(route('assessment.paper', $read, false), $rows['Sent and shut']['href']);
        $this->assertSame([null, null, null], [$rows['Fresh paper']['href'], $rows['Opens later']['href'], $rows['No attempts allowed']['href']]);
        $this->get($rows['Live sitting']['href'])->assertOk();
        $this->get($rows['Sent and shut']['href'])->assertOk();
    }

    /**
     * A SEB-only sitting is a rule the candidate reads before the clock starts, so the row names the browser it
     * must be sat in and carries the file that opens it. An ordinary sitting carries neither, and the permitted
     * builds never appear on a learner surface: whoever holds one can answer the request hash from any browser.
     */
    public function test_the_hall_names_the_browser_a_paper_must_be_sat_in(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $course = $this->offeringId('DEMO-CSC101-2026-1');
        $key = str_repeat('7a', 32);
        $this->sit($course, 'Open paper', ['closes_at' => now()->addDays(2)]);
        $sealed = $this->sit($course, 'Locked paper', ['closes_at' => now()->addDays(3),
            'security_policy' => json_encode(['require_seb' => true, 'seb_keys' => [$key]], JSON_THROW_ON_ERROR)]);
        $rows = array_column($this->hall()['rows'], null, 'title');

        $this->assertArrayNotHasKey('seb', $rows['Open paper']['hall'], 'A sitting that asks for no client leaves the rules card silent about one.');
        $this->assertSame(['required', 'configUrl', 'launchUrl', 'helpUrl'], array_keys($rows['Locked paper']['hall']['seb']));

        $seb = $rows['Locked paper']['hall']['seb'];
        $this->assertTrue($seb['required']);
        $this->assertSame(route('assessment.seb.config', $sealed, false), $seb['configUrl']);
        $this->assertSame(preg_replace('#^[a-z]+://#', '', route('assessment.seb.config', $sealed, absolute: true)),
            preg_replace('#^[a-z]+://#', '', $seb['launchUrl']),
            'SEB reads what follows the scheme as a host, so the link is the file address with its scheme swapped and nothing encoded.');
        $this->assertMatchesRegularExpression('#^seb(s)?://#', $seb['launchUrl']);
        $this->assertStringNotContainsString('%', $seb['launchUrl']);
        $this->assertSame('https://safeexambrowser.org/download_en.html', $seb['helpUrl']);
        $this->assertStringNotContainsString($key, (string) json_encode($rows, JSON_THROW_ON_ERROR), 'A permitted build is the hall\'s list, never the candidate\'s.');
    }

    public function test_no_mark_key_or_release_record_ever_reaches_the_hall_props(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->offeringId('DEMO-CSC101-2026-1');
        $seat = $this->enrolmentId($ada, $course);
        $exam = $this->sit($course, 'Mid-term', ['closes_at' => now()->addDays(2)]);
        $attempt = $this->sat($exam, $seat, 1, sent: false);
        $this->drawn($exam, $attempt, $course);
        $this->marked($exam, $seat);
        $props = $this->data(route('student.exams'));
        $wire = (string) json_encode($props, JSON_THROW_ON_ERROR);

        $this->assertCount(1, $props['exams']['rows'], 'The scan really did read a row, so an empty deny-list is not a missing row.');
        $this->assertSame([], $this->denyHits($props), 'A learner surface may not name a mark, a key, a question count or a release record at any depth.');
        $this->assertStringContainsString('Mid-term', $wire, 'The hall was populated before it was cleared.');

        foreach (['KEY_SECRET', 'Well argued', 'Hall grading reason', 'PRIVATE_VISIBILITY_SENTINEL', '4.00000000', '71.00000000'] as $leak) {
            $this->assertStringNotContainsString($leak, $wire);
        }
    }
}
