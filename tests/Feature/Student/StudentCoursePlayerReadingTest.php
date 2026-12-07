<?php

namespace Tests\Feature\Student;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Tests\Feature\Insights\AssessmentFixture;

/** What the player reads out as the learner works through the released lessons of one course. */
final class StudentCoursePlayerReadingTest extends StudentCoursePlayerCase
{
    use AssessmentFixture;

    public function test_the_pager_walks_the_released_lessons_and_stops_at_both_ends(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        $course = $this->course();
        $second = $this->lesson($course, 2, 'Second week', 'chapter');
        $third = $this->lesson($course, 3, 'Third week', 'chapter');
        $first = $this->player();
        $middle = $this->player($second);
        $this->assertNull($first['previous']);
        $this->assertSame(self::STEP, array_keys($first['next']));
        $this->assertSame([$second, 2], [$first['next']['id'], $first['next']['position']]);
        $this->assertSame([$first['currentId'], $third], [$middle['previous']['id'], $middle['next']['id']]);
        $last = $this->player($third);
        $this->assertSame($second, $last['previous']['id']);
        $this->assertNull($last['next']);
    }

    public function test_a_progress_line_appears_only_for_the_part_of_the_course_the_learner_can_measure(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->course();
        $this->assertSame([['label' => 'Content completed', 'value' => 0, 'caption' => '0 of 1 lesson']],
            $this->player()['meters']);
        $this->assessmentFixture($ada);
        $this->assertSame(['Content completed', 'Assignments submitted'],
            array_column($this->player()['meters'], 'label'));
        $this->markAttendance($ada, $course);
        $meters = $this->player()['meters'];
        $this->assertSame(self::METER, array_keys($meters[0]));
        $this->assertSame([['label' => 'Attendance', 'value' => 50, 'caption' => '2 sessions recorded']],
            array_slice($meters, 2));
        $this->takeLesson($ada, $course);
        $this->assertSame(['Content completed', 100, '1 of 1 lesson'],
            array_values($this->player()['meters'][0]));
        $this->assertSame($this->data(route('student.courses'))['courses']['courses'][0]['progress'],
            $this->player()['header']['progress']);
    }

    public function test_a_resource_offers_a_download_only_when_the_learner_may_keep_the_file(): void
    {
        $this->travelTo(self::NOON);
        Storage::fake('academic');
        $lesson = DB::table('modules')->where('offering_id', $this->course())->orderBy('position')->value('id');
        $this->loginAs('lecturer');
        $uploads = [['Kept notes', 'notes.pdf', "%PDF-1.4 notes\n", 1], ['Read only', 'sheet.py', 'print(1)\n', 0]];

        foreach ($uploads as $row) {
            $this->post(route('learning.revisions.store', [$this->course(), $lesson]), [
                'title' => $row[0], 'download_allowed' => $row[3],
                'file' => UploadedFile::fake()->createWithContent($row[1], $row[2]),
            ])->assertSessionHasNoErrors();
        }

        $this->loginAs('ada');
        $resources = collect($this->player()['resources'])->keyBy('name');
        $this->assertSame(['First reading', 'Kept notes', 'Read only'], $resources->keys()->all());
        $this->assertSame(['PDF', Number::fileSize(15), 'Text'], [$resources['Kept notes']['typeLabel'],
            $resources['Kept notes']['sizeLabel'], $resources['First reading']['typeLabel']]);
        $this->assertStringContainsString('/learning/files/', (string) $resources['Kept notes']['downloadHref']);
        $this->assertSame(['PY', null], [$resources['Read only']['typeLabel'], $resources['Read only']['downloadHref']]);
    }

    public function test_an_activity_is_listed_only_for_the_lesson_being_read(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $course = $this->course();
        $this->assessmentFixture($ada);
        $first = DB::table('modules')->where('offering_id', $course)->orderBy('position')->value('id');
        $second = $this->lesson($course, 2, 'Practice hour', 'chapter');
        $this->link($first, '=Outstanding');
        $this->link($second, 'Submitted work');
        $this->assertSame(['=Outstanding'], array_column($this->player()['activities'], 'title'));
        $activity = $this->player($second)['activities'][0];
        $this->assertSame(self::ACTIVITY, array_keys($activity));
        $this->assertSame(['Submitted work', 'Assignment', 'Submitted · 50% of result'],
            [$activity['title'], $activity['kindLabel'], $activity['detailLabel']]);
        $this->assertSame(route('assignments.show', $this->assignmentId('Submitted work')), $activity['href']);
    }

    public function test_a_course_with_nothing_released_still_opens_without_inventing_a_number(): void
    {
        $this->travelTo(self::NOON);
        $this->loginAs('ada');
        DB::table('modules')->where('offering_id', $this->course())->update(['kind' => 'draft:chapter']);
        $player = $this->player();
        $this->assertSame([[], [], []], [$player['meters'], $player['resources'], $player['activities']]);
        $this->assertSame([null, null, null, null], [
            $player['currentId'], $player['previous'], $player['next'], $player['updatedLabel'],
        ]);
    }
}
