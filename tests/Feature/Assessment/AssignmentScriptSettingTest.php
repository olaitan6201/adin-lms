<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentScore;
use App\Models\AuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsAssignmentDesk;

class AssignmentScriptSettingTest extends AssessmentCase
{
    use BuildsAssignmentDesk;

    #[TestWith(['marker'])]
    #[TestWith(['officer'])]
    public function test_disabled_scripts_are_refused_before_marking_or_return_writes(string $role): void
    {
        Storage::fake('academic');
        $assignment = $this->configuredAssignment();
        $assignment->forceFill(['return_marked_script' => false])->save();
        $version = $this->submit($assignment);
        $mark = $role === 'officer' ? "/admin/assignments/versions/$version->id/mark"
            : "/lecturer/courses/{$this->offering->id}/assignments/marks/$version->id";
        $script = fn () => UploadedFile::fake()->createWithContent('marked.txt', 'Annotation');
        $data = ['points' => '8', 'reason' => 'Guide', 'feedback' => 'Feedback only'];
        $before = AuditLog::count();
        $this->as($this->{$role})->post($mark, $data + ['script' => $script()])->assertSessionHasErrors('script');
        $this->assertDatabaseCount('assessment_scores', 0);
        $this->assertDatabaseCount('files', 0);
        $this->assertSame($before, AuditLog::count());
        $this->post($mark, $data)->assertSessionHasNoErrors();
        $score = AssessmentScore::sole();
        $before = AuditLog::count();
        $return = "/submission-versions/$version->id/return";
        $this->post($return, ['script' => $script()])->assertSessionHasErrors('script');
        $this->assertNull($score->fresh()->released_at);
        $this->assertDatabaseCount('files', 0);
        $this->assertSame($before, AuditLog::count());
        $this->post($return)->assertSessionHasNoErrors();
        $this->assertNotNull($score->fresh()->released_at);
        $this->assertNull($score->fresh()->marked_file_id);
        $this->post($return, ['script' => $script()])->assertSessionHasErrors('script');
        $this->assertSame(1, AuditLog::where('action', 'assignment.returned')->count());
        $this->as($this->officer)->get('/admin/assignments')->assertInertia(fn (Page $page) => $page
            ->where('queue.0.returnMarkedScript', false));
        $this->assertSame([], Storage::disk('academic')->allFiles());
    }
}
