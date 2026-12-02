<?php

namespace App\Services\Academics;

use App\Enums\OfferingAuditAction;
use App\Enums\OfferingStatus;
use App\Http\Requests\Admin\StoreOfferingRequest;
use App\Models\AuditLog;
use App\Models\Offering;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registers a course offering the institution is preparing by hand, before the registrar feed
 * first mentions it. The row is created empty and then carried through the existing prepare
 * transition, so the curriculum, term and section rules stay in OfferingLifecycle alone.
 */
final class OfferingIntake
{
    /** The reference has to be replayable by the roster feed, so it uses the feed identifier rules. */
    public const REFERENCE = '/^[a-zA-Z0-9][a-zA-Z0-9_.:\-]{0,127}$/';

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
     * The institutional section labels. Parallel classes of one course in one term are told apart
     * by these letters, so the operator picks one instead of inventing a label. Uniqueness within
     * the course and term stays with OfferingLifecycle, which owns the natural key.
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
        $offering = new Offering;

        try {
            DB::transaction(function () use ($request, $offering): void {
                $offering
                    ->forceFill([
                        'external_offering_id' => $request->reference(),
                        'status' => OfferingStatus::Draft,
                    ])
                    ->save();
                $this->lifecycle->change($offering, 'prepare', $request->preparation(), $request->user());
                $this->audit($request, $offering);
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            throw str_contains($error->getMessage(), 'external_offering_id')
                ? ValidationException::withMessages(['external_offering_id' => 'That offering reference is already registered.'])
                : $error;
        }

        return $offering;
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
