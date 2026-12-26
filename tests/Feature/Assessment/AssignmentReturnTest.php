<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentScore;
use App\Models\AuditLog;
use App\Models\Enrolment;
use App\Models\GroupMember;
use App\Models\StudyGroup;
use App\Models\SubmissionVersion;
use App\Models\User;
use App\Services\Assessment\DeskPoints;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsAssignmentDesk;

class AssignmentReturnTest extends AssessmentCase
{
    use BuildsAssignmentDesk;

    #[TestWith(['marker'])]
    #[TestWith(['officer'])]
    public function test_a_saved_mark_is_returned_once_without_changing_the_score(string $actor): void
    {
        Storage::fake('academic');
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);
        $mark = $actor === 'officer'
            ? "/admin/assignments/versions/$version->id/mark"
            : "/lecturer/courses/{$this->offering->id}/assignments/marks/$version->id";
        $this->as($this->{$actor})->post($mark, [
            'points' => '8.5',
            'reason' => 'Recorded against the guide',
            'feedback' => 'Private feedback',
            'script' => UploadedFile::fake()->createWithContent('marked.txt', 'Annotated answer'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $score = AssessmentScore::sole();
        $url = "/assignments/$assignment->id";
        $this->get("$url/files/$score->marked_file_id")->assertDownload('marked.txt');
        $this->as($this->member->student->user)->get($url)
            ->assertDontSee('Private feedback')
            ->assertInertia(fn (Page $page) => $page->where('rows.0.markedFiles', []));
        $this->get("$url/files/$score->marked_file_id")->assertNotFound();
        $return = "/submission-versions/$version->id/return";
        $this->post($return)->assertForbidden();
        $this->as($this->{$actor})->post($return)->assertRedirect();
        $this->assertNotNull($score->fresh()->released_at);
        $this->assertSame(1, AssessmentScore::count());
        $this->assertSame(1, $score->fresh()->revision);
        $this->assertSame('8.5', DeskPoints::show((string) $score->fresh()->points));
        $this->as($this->member->student->user)->get($url)
            ->assertSee('Private feedback')
            ->assertInertia(fn (Page $page) => $page
                ->where('rows.0.markedFiles', [$score->marked_file_id])
                ->has('rows.0.scores', 0));
        $this->get("$url/files/$score->marked_file_id")->assertDownload('marked.txt');
        $this->as($this->{$actor})->post($return)->assertRedirect();
        $this->assertSame(1, AuditLog::where('action', 'assignment.returned')->count());
        $this->assertDatabaseCount('assessment_scores', 1);
        $this->assertDatabaseCount('gradebook_publications', 0);
        $this->as($this->officer)->get('/admin/assignments')
            ->assertInertia(fn (Page $page) => $page
                ->where('queue.0.returned', true)
                ->where('queue.0.return', $return));
    }

    public function test_group_return_uses_frozen_recipients_and_an_optional_later_script(): void
    {
        Storage::fake('academic');
        $assignment = $this->configuredAssignment();
        $assignment->forceFill(['group_work' => true])->save();
        $group = StudyGroup::forceCreate(['offering_id' => $this->offering->id, 'name' => 'Red']);
        $second = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        foreach ([$this->member, $second] as $member) {
            GroupMember::forceCreate(['group_id' => $group->id, 'enrolment_id' => $member->id]);
        }
        $this->as($this->member->student->user)->post("/assignments/$assignment->id", [
            'body' => 'Group answer',
            'group_id' => $group->id,
        ])->assertSessionHasNoErrors();
        $version = SubmissionVersion::sole();
        $this->as($this->marker)->post("/submission-versions/$version->id/marks", [
            'points' => '8', 'reason' => 'Guide', 'feedback' => 'Group feedback',
        ])->assertSessionHasNoErrors();
        $outsider = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        GroupMember::where('enrolment_id', $second->id)->delete();
        GroupMember::forceCreate(['group_id' => $group->id, 'enrolment_id' => $outsider->id]);
        $this->post("/submission-versions/$version->id/return", [
            'script' => UploadedFile::fake()->createWithContent('group.txt', 'Group annotation'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $scores = AssessmentScore::all();
        $this->assertCount(2, $scores);
        $this->assertCount(1, $scores->pluck('marked_file_id')->unique());
        $this->assertTrue($scores->every(fn ($score): bool => $score->released_at !== null));
        $file = $scores->first()->marked_file_id;
        foreach ([$this->member, $second] as $member) {
            $this->as($member->student->user)->get("/assignments/$assignment->id/files/$file")
                ->assertDownload('group.txt');
        }
        $this->as($outsider->student->user)->get("/assignments/$assignment->id/files/$file")->assertNotFound();
        $this->assertSame(1, AuditLog::where('action', 'assignment.returned')->count());
    }

    public function test_unmarked_returns_and_unauthorized_markers_do_not_write(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);
        $url = "/submission-versions/$version->id/return";
        $this->as(User::factory()->create())->post($url)->assertForbidden();
        $this->as($this->marker)->post($url)->assertConflict();
        $this->assertDatabaseCount('assessment_scores', 0);
        $this->assertSame(0, AuditLog::where('action', 'assignment.returned')->count());
    }

    public function test_future_release_and_disabled_script_return_remain_private(): void
    {
        Storage::fake('academic');
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);
        $this->as($this->marker)->post("/submission-versions/$version->id/marks", [
            'points' => '8', 'reason' => 'Guide', 'feedback' => 'Later feedback', 'release' => 1,
            'script' => UploadedFile::fake()->createWithContent('marked.txt', 'Annotation'),
        ])->assertSessionHasNoErrors();
        $score = AssessmentScore::sole();
        $score->forceFill(['released_at' => now()->addHour()])->save();
        $url = "/assignments/$assignment->id";
        $this->as($this->member->student->user)->get($url)->assertDontSee('Later feedback');
        $this->get("$url/files/$score->marked_file_id")->assertNotFound();
        $score->forceFill(['released_at' => now()->subMinute()])->save();
        $assignment->forceFill(['return_marked_script' => false])->save();
        $this->get($url)->assertSee('Later feedback')
            ->assertInertia(fn (Page $page) => $page->where('rows.0.markedFiles', []));
        $this->get("$url/files/$score->marked_file_id")->assertNotFound();
    }
}
