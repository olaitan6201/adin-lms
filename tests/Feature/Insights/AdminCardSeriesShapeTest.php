<?php

namespace Tests\Feature\Insights;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * LMS-16-01's month-end series: the buckets drawn beside each headline card have to end at the number the card
 * prints, for a record older than the window as well as for one that crossed a new year. Both are compared to the
 * campus rows, so a bucket placed in the wrong month — or dropped before the window — is refused by the data.
 */
final class AdminCardSeriesShapeTest extends InsightCase
{
    use AdminCardTotals;
    use AdminDecisionWitnesses;
    use DepartmentalCampus;

    public function test_a_record_dated_before_the_window_still_ends_its_card_series(): void
    {
        $campus = $this->departmentalCampus();
        $this->loginAs('officer');
        $session = $this->runningSession();
        $seat = (string) DB::table('enrolments')->where('offering_id', $campus['live'])->where('status', 'registered')->value('id');
        $allocation = (string) DB::table('teaching_allocations as ta')->join('lecturers as l', 'l.id', '=', 'ta.lecturer_id')
            ->where('ta.offering_id', $campus['live'])->where('l.staff_number', 'DEMO-L2')->value('ta.id');
        DB::table('enrolments')->where('id', $seat)->update(['enrolled_at' => now('UTC')->subMonthsNoOverflow(9)]);
        DB::table('teaching_allocations')->where('id', $allocation)->update(['created_at' => now('UTC')->subMonthsNoOverflow(9)]);
        $page = $this->data('/admin/overview')['overview'];

        $this->assertSame($this->adminSeries($session->id)['values'], $page['enrolment']['values']);
        $this->assertSame($this->adminSeries($session->id)['lecturers'], $page['tiles'][2]['spark']['values']);
        $this->assertSame($this->numeric($page['tiles'][0]['value']), $this->numeric((string) end($page['enrolment']['values'])),
            'Registered students ends its month series below its own card.');
        $this->assertSame($this->numeric($page['tiles'][2]['value']), $this->numeric((string) end($page['tiles'][2]['spark']['values'])),
            'Active lecturers ends its month series below its own card.');
    }

    /** A January record belongs two buckets after November, so the series has to carry the year it rolled into. */
    public function test_a_series_that_crosses_a_new_year_keeps_its_buckets(): void
    {
        $campus = $this->departmentalCampus();
        $seat = (string) DB::table('enrolments')->where('offering_id', $campus['live'])->where('status', 'registered')->value('id');
        $learner = (string) DB::table('enrolments')->where('id', $seat)->value('student_id');
        $this->travelTo(Carbon::parse('2027-05-15 09:00', 'UTC'));
        DB::table('enrolments')->where('student_id', $learner)->update(['enrolled_at' => Carbon::parse('2027-01-20', 'UTC')]);
        $this->loginAs('officer');
        $page = $this->data('/admin/overview')['overview'];
        $session = (string) $this->runningSession()->id;

        $this->assertSame(['Nov', 'Dec', 'Jan', 'Feb', 'Mar', 'Apr', 'May'], $page['enrolment']['labels'], 'The card months do not carry the new year.');
        $this->assertSame($this->adminSeries($session)['values'], $page['enrolment']['values'], 'A record of January is not bucketed two months after November.');
        $this->assertSame($this->adminCards($session), array_column($page['tiles'], 'value', 'label'));
    }

    private function numeric(?string $value): ?int
    {
        return $value === null ? null : (int) str_replace([',', '%'], '', $value);
    }
}
