<?php

namespace Tests\Support;

use App\Enums\OfferingStatus;
use App\Models\CurriculumCourse;
use App\Models\Enrolment;
use App\Models\Gradebook;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\TeachingAllocation;
use App\Services\Operations\TextAssetArchive;
use Illuminate\Http\UploadedFile;

/**
 * The course package door, opened with a grading policy inside it. A lecturer's own setup refuses rounding and
 * boundary input, so this is the reachable way to hand a course a grading policy as configuration rather than
 * as typed choices.
 *
 * Use inside a class that extends Tests\Feature\Assessment\AssessmentCase: import() publishes the destination,
 * enrols a learner into it and leaves that learner in $this->member, so the marks travel the ordinary desks.
 */
trait ImportsGradingPolicyPackage
{
    /** A scale carrying none of the shipped A–F letters, so a label can only have come from the package.
     * @var list<array{minimum: string, grade: string, set: null, points: string}> */
    public const SCALE = [
        ['minimum' => '85', 'grade' => 'Distinction', 'set' => null, 'points' => '4'],
        ['minimum' => '75', 'grade' => 'Merit', 'set' => null, 'points' => '3'],
        ['minimum' => '70', 'grade' => 'Pass', 'set' => null, 'points' => '2'],
        ['minimum' => '0', 'grade' => 'Refer', 'set' => null, 'points' => '0'],
    ];

    /** Levels worth five and five, so the highest across both criteria reaches the ten the item can reach.
     * @var array{guide: string, criteria: list<array<string, mixed>>} */
    public const RUBRIC = [
        'guide' => 'Judge the claim and the sources behind it.',
        'criteria' => [
            ['title' => 'Argument', 'description' => 'State a clear claim.', 'levels' => [
                ['label' => 'Absent', 'points' => '0', 'description' => 'No claim.'],
                ['label' => 'Partly', 'points' => '3', 'description' => 'A claim without reach.'],
                ['label' => 'Complete', 'points' => '5', 'description' => 'A claim the reader can follow.'],
            ]],
            ['title' => 'Evidence', 'description' => 'Support the claim.', 'levels' => [
                ['label' => 'Absent', 'points' => '0', 'description' => 'No evidence.'],
                ['label' => 'Partly', 'points' => '2', 'description' => 'One source behind it.'],
                ['label' => 'Complete', 'points' => '5', 'description' => 'Sources that carry the claim.'],
            ]],
        ],
    ];

    /** Two components whose shares total one hundred, marked through the ledger desks. Distinct from
     * AssessmentCase::components(), the setup form payload: a trait method would replace that parent method.
     *
     * @return list<array<string, mixed>> */
    public static function packageComponents(): array
    {
        return [
            self::row('manual', 'Coursework', '60', '12'),
            self::row('attendance', 'Tutorials', '40', '10'),
        ];
    }

    /** One assessment row as the package writes it: a component, its share, and what it can reach.
     * @return array<string, mixed> */
    public static function row(
        string $kind,
        string $title,
        string $weight,
        string $maximum,
        ?array $rubric = null,
    ): array {
        return [
            'title' => $title,
            'kind' => $kind,
            'weight' => $weight,
            'maximum' => $maximum,
            'module' => null,
            'rubric' => $rubric,
            'definition' => $kind === 'assignment' ? self::assignmentDefinition() : null,
        ];
    }

    /** The brief a submitted assignment arrives under, open now so the learner can hand work in.
     * @return array<string, mixed> */
    public static function assignmentDefinition(): array
    {
        return [
            'instructions' => 'Argue from the readings and cite them.',
            'max_bytes' => 20000,
            'accepted_formats' => ['txt'],
            'editable' => true,
            'group_work' => false,
            'late_policy' => ['allow' => false],
            'opens_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600),
            'due_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600),
            'closes_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 86400),
            'references' => [],
        ];
    }

    /** @return array<string, mixed> */
    public static function packagePolicy(): array
    {
        return ['rounding' => 'floor', 'boundaries' => self::SCALE, 'scale_versions' => []];
    }

    /** @param array<string, mixed> $policy
     * @param list<array<string, mixed>> $items */
    public function packageFile(array $policy, array $items): UploadedFile
    {
        $bytes = TextAssetArchive::write(['backup.json' => json_encode([
            'format' => 'adin-course-3',
            'lessons' => [],
            'forums' => [],
            'assessment' => ['policy' => $policy, 'items' => $items, 'banks' => []],
        ], JSON_THROW_ON_ERROR)]);

        return UploadedFile::fake()->createWithContent('course.zip', $bytes);
    }

    /** A draft course the marker may import into, teach, and grade. */
    public function draftTarget(): Offering
    {
        $target = Offering::factory()->create(['curriculum_course_id' => CurriculumCourse::factory()]);
        $this->artisan('authority:grant', [
            'user' => $this->marker->id,
            'role' => 'institutional_admin',
            'scope' => 'institution',
        ])->assertSuccessful();
        TeachingAllocation::factory()->create([
            'offering_id' => $target->id,
            'lecturer_id' => Lecturer::where('user_id', $this->marker->id)->sole()->id,
        ]);
        $this->artisan('authority:grant', [
            'user' => $this->marker->id,
            'role' => 'lecturer',
            'scope' => "offering:$target->id",
        ])->assertSuccessful();

        return $target;
    }

    /** Imports the package, opens the course for work and enrols the learner the marks are recorded against.
     * @param  array<string, mixed>  $policyOverrides
     * @param  list<array<string, mixed>>  $items
     */
    public function import(array $policyOverrides, array $items): Gradebook
    {
        $target = $this->draftTarget();
        $this->as($this->marker)->postJson("/operations/courses/$target->id/import", [
            'package' => $this->packageFile(array_merge(self::packagePolicy(), $policyOverrides), $items),
        ])->assertCreated()->assertJsonPath('imported', count($items));
        $target->forceFill([
            'status' => OfferingStatus::Published,
            'semester_id' => Semester::factory()->create()->id,
            'section' => 'A',
            'delivery_mode' => 'online',
            'approved_by' => $this->officer->id,
            'approved_at' => now(),
        ])->save();
        $this->member = Enrolment::factory()->create(['offering_id' => $target->id]);

        return Gradebook::sole();
    }
}
