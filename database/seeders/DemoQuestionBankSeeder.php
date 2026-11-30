<?php

namespace Database\Seeders;

use App\Enums\QuestionBankAccess;
use App\Models\Offering;
use App\Models\QuestionBank;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Demo question banks carrying the prototype's two access states: an objective bank is officers-only
 * and a comprehension bank is open to its lecturer. The prototype's own course codes are not part of
 * the demo campus, so each bank is attached to the demo offering that plays the same role.
 */
final class DemoQuestionBankSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new LogicException('The demo question banks are for local and test databases only.');
        }

        DB::transaction(function (): void {
            foreach ([
                ['DEMO-CSC101-2026-1', 'Objective bank', QuestionBankAccess::Restricted],
                ['DEMO-CSC102-2026-1', 'Comprehension prompts', QuestionBankAccess::Open],
            ] as [$reference, $topic, $access]) {
                $offering = Offering::where('external_offering_id', $reference)->sole();
                $course = $offering->curriculumCourse->course_id;
                $bank = QuestionBank::where('course_id', $course)->where('topic', $topic)->first();
                if ($bank === null) {
                    QuestionBank::forceCreate(['course_id' => $course, 'topic' => $topic, 'access' => $access]);
                }
            }
        });
    }
}
