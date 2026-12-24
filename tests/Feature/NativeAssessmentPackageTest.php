<?php

namespace Tests\Feature;

use App\Enums\OfferingStatus;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\AssignmentReference;
use App\Models\AttemptQuestion;
use App\Models\CurriculumCourse;
use App\Models\Enrolment;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\ExamSlot;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradeBoundary;
use App\Models\LearningMaterial;
use App\Models\Lecturer;
use App\Models\MaterialVersion;
use App\Models\Module;
use App\Models\Offering;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\Semester;
use App\Models\TeachingAllocation;
use App\Services\Assessment\DeskPoints;
use App\Services\Learning\PrivateUpload;
use Dompdf\Dompdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Assessment\AssessmentCase;
use ZipArchive;

class NativeAssessmentPackageTest extends AssessmentCase
{
    private string $pdf;

    private function mixedCourse(): void
    {
        Storage::fake('academic');
        $document = new Dompdf;
        $document->loadHtml('<h1>Field methods</h1><p>Record two observations.</p>');
        $document->render();
        $this->pdf = $document->output();
        $this->setupItems(['assignment', 'exam']);
        $lesson = Module::factory()->create(['offering_id' => $this->offering->id]);
        $material = LearningMaterial::factory()->create(['module_id' => $lesson->id]);
        $file = app(PrivateUpload::class)->store(UploadedFile::fake()->createWithContent('Reading.pdf', $this->pdf));
        MaterialVersion::factory()->create(['material_id' => $material->id, 'file_id' => $file->id]);
        $assignment = AssessmentItem::where('kind', 'assignment')->sole();
        $assignment->forceFill(['module_id' => $lesson->id])->save();
        $exam = AssessmentItem::where('kind', 'exam')->sole();
        $window = ['opens_at' => now()->subHour()->startOfSecond(), 'closes_at' => now()->addDay()->startOfSecond()];
        $this->post("/assessment-items/$assignment->id/assignment", $window + [
            'due_at' => now()->addHour(), 'instructions' => 'Summarise the reading.', 'max_bytes' => 20000,
            'formats' => ['txt', 'pdf'], 'reference' => UploadedFile::fake()->createWithContent('Brief.pdf', $this->pdf),
            'rubric' => 'Evidence',
            'criteria' => [[
                'title' => 'Analysis', 'description' => null,
                'levels' => [
                    ['label' => 'Absent', 'points' => '0', 'description' => null],
                    ['label' => 'Complete', 'points' => '10', 'description' => 'Full evidence'],
                ],
            ]],
        ])->assertSessionHasNoErrors();
        $sitting = Examination::forceCreate(['item_id' => $exam->id] + $window + ['duration_seconds' => 1200, 'max_attempts' => 1,
            'shuffle_options' => true, 'shuffle_questions' => false]);
        foreach ([ // each bank holds one question, and the paper pays 9 of the 10 marks the item can reach.
            ['Soils', '6.00', ['kind' => 'gap_fill', 'prompt' => 'Name the texture: {{a}}', 'gaps' => [['PRIVATE_KEY']]]],
            ['Fieldwork', '3.00', ['kind' => 'essay', 'prompt' => 'Describe the site.']],
        ] as $position => [$topic, $mark, $question]) {
            $this->post('/lecturer/cbt/questions', ['course' => $this->offering->curriculumCourse->course_id, 'topic' => $topic] + $question)->assertSessionHasNoErrors();
            ExamSlot::forceCreate(['exam_id' => $sitting->id, 'position' => $position + 1, 'points' => $mark,
                'question_id' => Question::whereHas('bank', fn ($bank) => $bank->where('topic', $topic))->sole()->id]);
        }
        $assignment = Assignment::sole();
        $this->as($this->member->student->user)->post("/assignments/$assignment->id", ['body' => 'PRIVATE_SCRIPT'])->assertRedirect();
        $this->post("/examinations/$sitting->id/start")->assertRedirect();
        $attempt = ExaminationAttempt::sole();
        $slot = AttemptQuestion::where('attempt_id', $attempt->id)->orderBy('position')->firstOrFail();
        $this->putJson("/attempts/$attempt->id/answers/$slot->id", ['revision' => 0, 'answer' => ['a' => 'PRIVATE_RESPONSE']])->assertOk();
        Grade::forceCreate(['enrolment_id' => $this->member->id, 'policy_id' => Gradebook::sole()->policy_id, 'revision' => 1,
            'total_percent' => 61, 'grade' => 'C', 'moderation_note' => 'PRIVATE_GRADE']);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_restores_assessments_to_a_different_course_with_local_ids_and_no_personal_records(bool $legacy): void
    {
        $this->mixedCourse();
        $target = Offering::factory()->create(['curriculum_course_id' => CurriculumCourse::factory()]);
        $path = "/operations/courses/{$this->offering->id}/export/native";
        $this->getJson($path)->assertForbidden();
        $this->as($this->officer)->getJson($path)->assertForbidden();
        $this->artisan('authority:grant', ['user' => $this->officer->id, 'role' => 'institutional_admin', 'scope' => 'institution'])->assertSuccessful();
        $this->getJson($path)->assertForbidden();
        $this->authorizeExchange();
        $download = $this->as($this->marker)->get($path)->assertOk()->assertDownload();
        $package = UploadedFile::fake()->createWithContent('Course.zip', $download->getContent());
        $zip = new ZipArchive;
        $zip->open($package->getPathname());
        $manifest = $zip->getFromName('backup.json');
        $this->assertStringContainsString('PRIVATE_KEY', $manifest);
        $this->assertStringContainsString('"bank":0,"question":0},{"points"', $manifest); // a slot names its bank, its question, and the marks
        foreach (['PRIVATE_SCRIPT', 'PRIVATE_RESPONSE', 'PRIVATE_GRADE', $this->member->id, $this->officer->id, $this->offering->id] as $private) {
            $this->assertStringNotContainsString($private, $manifest);
        }

        if ($legacy) {
            $old = json_decode($manifest, true, flags: JSON_THROW_ON_ERROR);
            $old['format'] = 'adin-course-3';
            unset($old['lessons'][0]['materials'][0]['ref']);
            $zip->addFromString('backup.json', json_encode($old, JSON_THROW_ON_ERROR));
        }
        $zip->close();
        $this->as($this->marker)->postJson("/operations/courses/$target->id/import", ['package' => $package])->assertForbidden();
        $this->authorizeTarget($target);
        $this->postJson("/operations/courses/$target->id/import", ['package' => $package])->assertCreated()->assertJsonPath('imported', 5);
        $book = Gradebook::where('offering_id', $target->id)->sole();
        $this->assertEquals(
            ['A' => '5', 'B' => '4', 'C' => '3', 'D' => '2', 'E' => '1', 'F' => '0'],
            GradeBoundary::where('policy_id', $book->policy_id)->get()
                ->mapWithKeys(fn (GradeBoundary $band): array => [
                    $band->grade => DeskPoints::show($band->points === null ? null : (string) $band->points),
                ])
                ->all(),
        );
        $item = AssessmentItem::where('gradebook_id', $book->id)->where('kind', 'assignment')->sole();
        $this->assertSame($target->id, $item->module->offering_id);
        $original = AssessmentItem::where('kind', 'assignment')->whereKeyNot($item->id)->sole();
        $this->assertSame('Full evidence', $item->rubric['criteria'][0]['levels'][1]['description']);
        $this->assertNotSame($original->rubric['criteria'][0]['id'], $item->rubric['criteria'][0]['id']);
        $assignment = Assignment::where('item_id', $item->id)->sole();
        $file = AssignmentReference::where('assignment_id', $assignment->id)->sole()->file;
        $this->assertSame('Brief.pdf', $file->filename);
        $this->assertSame($this->pdf, Storage::disk('academic')->get($file->object_key));
        $this->assertStringStartsWith('assessments/', $file->object_key);
        $source = Assignment::whereKeyNot($assignment->id)->sole();
        $this->assertEquals($source->due_at, $assignment->due_at);
        $exam = Examination::where('item_id', AssessmentItem::where('gradebook_id', $book->id)->where('kind', 'exam')->sole()->id)->sole();
        $slots = ExamSlot::with('question.bank', 'question.latestVersion')->where('exam_id', $exam->id)->orderBy('position')->get();
        $this->assertSame([$target->curriculumCourse->course_id], $slots->pluck('question.bank.course_id')->unique()->values()->all());
        $this->assertSame([['Name the texture: {{a}}', '6'], ['Describe the site.', '3']],
            $slots->map(fn (ExamSlot $slot): array => [$slot->question->latestVersion->prompt, DeskPoints::show((string) $slot->points)])->all());
        $this->assertSame('10', DeskPoints::show((string) $exam->item->maximum_score)); // the paper pays 9 of these marks and still restores
        foreach (['submissions', 'submission_versions', 'examination_responses', 'examination_attempts', 'enrolments', 'grades'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }

        // The package may only land on an empty draft, and a paper may only be sat from a published course, so
        // the target has to cross that line before the fixture enrols anyone into it.
        $target->forceFill([
            'status' => OfferingStatus::Published,
            'semester_id' => Semester::factory()->create()->id,
            'section' => 'A',
            'delivery_mode' => 'online',
            'approved_by' => $this->officer->id,
            'approved_at' => now(),
        ])->save();
        $newMember = Enrolment::factory()->create(['offering_id' => $target->id]);
        $this->as($newMember->student->user)->get("/assignments/$assignment->id/files/$file->id")->assertDownload('Brief.pdf');
        $this->as($newMember->student->user)->post("/examinations/$exam->id/start")->assertRedirect();
        $attempt = ExaminationAttempt::where('exam_id', $exam->id)->sole();
        $this->get("/attempts/$attempt->id")->assertOk()->assertDontSee('PRIVATE_KEY');
        $drawn = AttemptQuestion::with('version.question')->where('attempt_id', $attempt->id)->orderBy('position')->get();
        $this->assertSame(2, $drawn->count());
        $this->assertSame($slots[0]->question_id, $drawn[0]->version->question_id);
        $this->assertSame([['slot' => 'a', 'accepted' => ['PRIVATE_KEY']]], $drawn[0]->version->marking_key['gaps']);
    }

    public function test_a_slot_naming_an_uncarried_question_or_a_paper_over_its_maximum_is_refused(): void
    {
        $this->mixedCourse();
        $this->authorizeExchange();
        $path = "/operations/courses/{$this->offering->id}/export/native";
        $download = $this->as($this->marker)->get($path)->assertOk();
        $target = Offering::factory()->create(['curriculum_course_id' => $this->offering->curriculum_course_id]);
        $this->authorizeTarget($target);
        $this->postJson("/operations/courses/$target->id/import", ['package' => UploadedFile::fake()->createWithContent('same.zip', $download->getContent())])->assertConflict();
        $this->assertDatabaseMissing('modules', ['offering_id' => $target->id]);
        $this->assertDatabaseCount('files', 2);
        $stray = UploadedFile::fake()->createWithContent('stray.zip', $download->getContent());
        $zip = new ZipArchive;
        $zip->open($stray->getPathname());
        $manifest = json_decode($zip->getFromName('backup.json'), true, flags: JSON_THROW_ON_ERROR);
        $paper = array_search('exam', array_column($manifest['assessment']['items'], 'kind'), true);
        $manifest['assessment']['items'][$paper]['definition']['slots'][0]['question'] = 9; // each carried bank holds one question
        $zip->addFromString('backup.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        $zip->close();
        $this->postJson("/operations/courses/$target->id/import", ['package' => $stray])->assertUnprocessable()->assertJsonPath('errors.package.0', 'A paper slot names a question this package does not carry.');
        $this->assertDatabaseMissing('gradebooks', ['offering_id' => $target->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'course.imported', 'subject_key' => 'offerings:'.$target->id]);
        ExamSlot::where('exam_id', Examination::sole()->id)->update(['points' => 7]); // every slot pays 7, so the paper now wants 14 of its 10 marks
        $this->getJson($path)->assertUnprocessable()->assertJsonPath('errors.package.0', 'The marks a paper assigns are more than the paper can reach.');
        $foreign = QuestionBank::forceCreate(['topic' => 'Other department', 'course_id' => CurriculumCourse::factory()->create()->course_id]);
        ExamSlot::where('exam_id', Examination::sole()->id)->update(['question_id' => Question::forceCreate(['bank_id' => $foreign->id])->id]);
        $this->getJson($path)->assertUnprocessable()->assertJsonPath('errors.package.0', 'Exam slot references a question this package does not carry.');
    }

    private function authorizeExchange(): void
    {
        $this->artisan('authority:grant', ['user' => $this->marker->id, 'role' => 'institutional_admin', 'scope' => 'institution'])->assertSuccessful();
    }

    private function authorizeTarget(Offering $target): void
    {
        TeachingAllocation::factory()->create(['offering_id' => $target->id, 'lecturer_id' => Lecturer::where('user_id', $this->marker->id)->sole()->id]);
        $this->artisan('authority:grant', ['user' => $this->marker->id, 'role' => 'lecturer', 'scope' => "offering:$target->id"])->assertSuccessful();
    }
}
