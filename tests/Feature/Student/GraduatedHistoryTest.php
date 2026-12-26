<?php

namespace Tests\Feature\Student;

use App\Models\Assignment;
use App\Models\Enrolment;
use App\Models\GradingPolicy;
use App\Models\SubmissionVersion;
use Database\Seeders\DemoTeachingWeekSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Support\ReleasesPastResult;

/**
 * LMS-02-03 walked whole on the demo campus: one learner graduates and their own record still holds the
 * current and the past offering with the score that was released, while the work they filed and the result
 * that was posted survive the withdrawal and a fellow learner keeps their own access.
 */
final class GraduatedHistoryTest extends StudentOverviewCase
{
    use ReleasesPastResult;

    public function test_a_graduated_learner_keeps_the_record_and_no_fellow_student_reads_it(): void
    {
        $this->seed(DemoTeachingWeekSeeder::class);
        $ada = $this->loginAs('ada');
        $current = Enrolment::query()
            ->where('student_id', $ada->student->id)
            ->where('offering_id', $this->offeringId('DEMO-CSC101-2026-1'))
            ->sole();
        $policy = (string) GradingPolicy::sole()->id;

        $this->post(route('assignments.submit', Assignment::sole()), ['body' => 'My reflection'])
            ->assertSessionHasNoErrors();
        $released = $this->record('grades', [
            'policy_id' => $policy, 'enrolment_id' => $current->id, 'revision' => 1, 'total_percent' => 71,
            'grade' => 'A', 'moderation_status' => 'approved', 'approved_by' => $this->officerId(),
            'approved_at' => now()->subDay(), 'published_at' => now()->subHour(),
        ]);
        $this->record('grades', [
            'policy_id' => $policy, 'enrolment_id' => $current->id, 'revision' => 2, 'total_percent' => 59,
            'grade' => 'DRAFT', 'moderation_status' => 'correction_requested', 'approved_by' => $this->officerId(),
            'approved_at' => now(), 'published_at' => now(),
        ]);
        $this->releasePastSession((string) $ada->student->id, $policy);

        $posted = (array) DB::table('grades')->where('id', $released)->first();
        $filed = SubmissionVersion::sole();
        $seats = Enrolment::query()->where('student_id', $ada->student->id)->count();

        $this->loginAs('officer');
        $feed = fn (string $rows) => ['feed' => UploadedFile::fake()->createWithContent('registrar.csv', $rows)];
        $this->post('/students/feeds/registrations', $feed(
            "student_id,offering_id,status,revision\nDEMO-ADA,DEMO-CSC101-2026-1,withdrawn,2",
        ))->assertSessionHasNoErrors();
        $this->post('/students/feeds/profiles', $feed(
            "student_id,matric_number,name,email,programme,level,session,status\n"
            .'DEMO-ADA,ADA/001,Ada,ada@example.test,DEMO-BSC,100,2026/2027,graduated',
        ))->assertSessionHasNoErrors();

        $this->loginAs('ada');
        $history = $this->get(route('students.history', $ada->student))->assertOk();
        $records = collect($history->inertiaProps('records'));

        // A learner reading their own record is not offered a register they would be refused at.
        $this->assertSame(route('student.overview', absolute: false), $history->inertiaProps('return')['href']);
        $this->get($history->inertiaProps('return')['href'])->assertOk();

        $this->assertSame('graduated', $history->inertiaProps('student')['status']);
        $this->assertSame(
            ['DEMO-CSC101-2026-1', 'DEMO-CSC102-2026-1', 'DEMO-PAST-2024-1'],
            $records->pluck('external_offering_id')->all(),
            'A graduated learner lost an offering from their own record.',
        );
        $this->assertSame('withdrawn', $records->firstWhere('external_offering_id', 'DEMO-CSC101-2026-1')['status']);
        $this->assertSame('registered', $records->firstWhere('external_offering_id', 'DEMO-PAST-2024-1')['status']);
        $this->assertScore($records, 'DEMO-CSC101-2026-1', 'A', '71');
        $this->assertScore($records, 'DEMO-PAST-2024-1', 'PASS', '61');
        $this->assertNull(
            $records->firstWhere('external_offering_id', 'DEMO-CSC102-2026-1')['result'],
            'An offering without a released result invented one.',
        );

        $this->assertDatabaseCount('grades', 3);
        $this->assertSame($seats, Enrolment::query()->where('student_id', $ada->student->id)->count());
        $this->assertSame($posted, (array) DB::table('grades')->where('id', $released)->first());
        $this->assertSame($filed->receipt, SubmissionVersion::sole()->receipt);
        $this->assertSame(
            $current->id,
            SubmissionVersion::sole()->submission->enrolment_id,
            'The filed work lost its seat once the learner withdrew.',
        );

        $this->get(route('student.courses.play', $current->offering_id))->assertNotFound();
        $this->loginAs('tunde');
        $this->get(route('students.history', $ada->student))->assertForbidden();
        $this->get(route('student.courses.play', $current->offering_id))->assertOk();
    }

    private function officerId(): string
    {
        return (string) DB::table('users')->where('email', 'officer@demo.example.test')->value('id');
    }

    private function assertScore(Collection $records, string $external, string $grade, string $points): void
    {
        $result = $records->firstWhere('external_offering_id', $external)['result'];

        $this->assertSame($grade, $result['grade'], "$external released another grade.");
        $this->assertSame($points, $result['total_percent'], "$external released another score.");
    }
}
