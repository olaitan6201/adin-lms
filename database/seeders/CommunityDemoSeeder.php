<?php

namespace Database\Seeders;

use App\Models\Forum;
use App\Models\GroupMember;
use App\Models\Offering;
use App\Models\StudyGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

final class CommunityDemoSeeder extends Seeder
{
    /** The prototype learners who stand on the two teams, in the order the desks list them. */
    private const TEAMS = [
        'Team Alpha' => ['0812', '0819'],
        'Team Beta' => ['0826', '0833'],
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new LogicException('Community demo forums require local or testing mode.');
        }

        $this->call(DemoCampusSeeder::class);
        $course = Offering::where('external_offering_id', 'DEMO-CSC101-2026-1')->sole();
        Forum::firstOrCreate(['offering_id' => $course->id, 'group_id' => null, 'title' => 'Computing seminar']);
        $this->studyGroups($course);
    }

    /**
     * The two teams the group hand-in and pair-review desks demonstrate with. Membership is keyed on the
     * enrolment rather than the account, because a team submits once for the course record it holds.
     */
    private function studyGroups(Offering $course): void
    {
        foreach (self::TEAMS as $name => $learners) {
            $group = StudyGroup::firstOrCreate(['offering_id' => $course->id, 'name' => $name]);
            foreach ($learners as $learner) {
                GroupMember::firstOrCreate([
                    'group_id' => $group->id,
                    'enrolment_id' => $this->enrolment($course, $learner),
                ]);
            }
        }
    }

    private function enrolment(Offering $course, string $learner): string
    {
        $enrolment = DB::table('enrolments as e')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->where('e.offering_id', $course->id)
            ->where('s.external_student_id', "PROTO-STU-{$learner}")
            ->value('e.id');

        if ($enrolment === null) {
            throw new LogicException("Prototype learner {$learner} is not enrolled on {$course->external_offering_id}.");
        }

        return (string) $enrolment;
    }
}
