<?php

namespace App\Services\Academics;

use App\Enums\OfferingAuditAction;
use App\Enums\OfferingStatus;
use App\Http\Requests\Admin\StoreOfferingRequest;
use App\Models\AuditLog;
use App\Models\CurriculumCourse;
use App\Models\Offering;
use App\Models\Semester;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registers a course offering the institution is preparing by hand, before the registrar feed
 * first mentions it. The row is created with the reference this service mints and is then carried
 * through the existing prepare transition, so the curriculum, term and section rules stay in
 * OfferingLifecycle alone.
 */
final class OfferingIntake
{
    /** How many suffixes one course, term and section may carry before the desk refuses to name another. */
    private const SUFFIXES = 100;

    /**
     * The modes the lifecycle will accept, served to the intake panel so the operator chooses
     * instead of typing. StoreOfferingRequest validates against the same list.
     *
     * @return list<string>
     */
    public static function modes(): array
    {
        return OfferingLifecycle::MODES;
    }

    /**
     * The institutional section labels. Parallel classes of one course in one term are told apart by
     * these letters. The register filter offers them; hand intake takes the next free one itself, and
     * uniqueness within the course and term stays with OfferingLifecycle, which owns the natural key.
     *
     * @return list<string>
     */
    public static function sections(): array
    {
        return range('A', 'Z');
    }

    public function __construct(private OfferingLifecycle $lifecycle) {}

    public function register(StoreOfferingRequest $request): Offering
    {
        $chosen = $request->preparation();
        $preparation = [...$chosen, 'section' => $this->nextSection($chosen['curriculum_course_id'], $chosen['semester_id'])];
        $offering = new Offering;

        try {
            DB::transaction(function () use ($preparation, $offering, $request): void {
                $offering
                    ->forceFill([
                        'external_offering_id' => $this->reserve($preparation),
                        'status' => OfferingStatus::Draft,
                    ])
                    ->save();
                $this->lifecycle->change($offering, 'prepare', $preparation, $request->user());
                $this->audit($request, $offering);
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            throw str_contains($error->getMessage(), 'external_offering_id')
                ? ValidationException::withMessages(['external_offering_id' => 'Another offering took that reference while this one was being registered. Submit again.'])
                : $error;
        }

        return $offering;
    }

    /**
     * The section label hand intake takes for itself: the first institutional label this course and
     * term does not already carry. OfferingLifecycle still refuses a label another write claimed in
     * between, so a collision answers as a section error rather than a duplicate offering.
     */
    private function nextSection(string $course, string $semester): string
    {
        $taken = Offering::where('curriculum_course_id', $course)
            ->where('semester_id', $semester)
            ->pluck('section')
            ->filter()
            ->all();

        foreach (self::sections() as $label) {
            if (! in_array($label, $taken, true)) {
                return $label;
            }
        }

        throw ValidationException::withMessages([
            'section' => 'This course has no free section label left in the selected semester.',
        ]);
    }

    /**
     * The reference is minted here rather than typed, because hand intake exists for offerings the registrar
     * has not delivered yet and the desk holds no upstream value for one. Course, term and section give it the
     * shape the register already reads, and a free suffix is taken when that combination carries more than one
     * offering. The portal feed publishes its own code into the same column, so a scheduled offering and a
     * hand-made one sit side by side without either re-keying the other.
     *
     * @param  array{curriculum_course_id: string, semester_id: string, section: string, delivery_mode: string}  $preparation
     */
    private function reserve(array $preparation): string
    {
        $base = $this->base($preparation);

        for ($suffix = 0; $suffix < self::SUFFIXES; $suffix++) {
            $candidate = $suffix === 0 ? $base : $base.'-'.$suffix;

            if (! Offering::where('external_offering_id', $candidate)->exists()) {
                return $candidate;
            }
        }

        throw ValidationException::withMessages([
            'external_offering_id' => 'This course, term and section already hold too many offerings to name another.',
        ]);
    }

    /**
     * @param  array{curriculum_course_id: string, semester_id: string, section: string, delivery_mode: string}  $preparation
     */
    private function base(array $preparation): string
    {
        $code = CurriculumCourse::with('course:id,code')->findOrFail($preparation['curriculum_course_id'])->course?->code;
        $year = Semester::findOrFail($preparation['semester_id'])->starts_on?->format('Y');
        $parts = array_filter([$code, $year, $preparation['section']], fn (?string $part): bool => filled($part));
        $reference = strtoupper(implode('-', $parts));

        return substr(trim(preg_replace('/[^A-Z0-9_.:\-]+/', '-', $reference) ?? $reference, '-') ?: $reference, 0, 118);
    }

    private function audit(StoreOfferingRequest $request, Offering $offering): void
    {
        AuditLog::forceCreate([
            'actor_id' => $request->user()->id,
            'subject_key' => AuditLog::subject($offering),
            'action' => OfferingAuditAction::OfferingCreated->value,
            'occurred_at' => now(),
            'details' => [
                'external_offering_id' => $offering->external_offering_id,
                'curriculum_course_id' => $offering->curriculum_course_id,
                'semester_id' => $offering->semester_id,
                'section' => $offering->section,
                'delivery_mode' => $offering->delivery_mode,
            ],
        ]);
    }
}
