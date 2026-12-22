<?php

namespace App\Services\Portal;

/**
 * The published registrations, read by the code an enrolment answers to rather than by an LMS row it may become.
 *
 * `enrolments.registration_code` is the institution's proof of which registration put a learner in a class, and an
 * enrolment that names none is a place in a class nothing upstream stands behind. These registers cannot answer the
 * question: `official_registrations` holds only the codes a registrar has accepted, so a check against them would
 * report every registration awaiting review as news the portal never sent, and a learner would be enrolled against
 * a record the feed has no business minting. The export is read instead, in the portal's own codes — which is also
 * the only shape a preview can weigh, since a preview carries no ids to look a register up by.
 *
 * As with {@see PortalRequirementIndex}, this reads the whole view and not the part one pass walked, so a load capped
 * with `--limit` cannot turn a published registration into news the portal never sent. A row the export publishes
 * without its learner or its session registers nobody in nothing, and a row the portal marks withdrawn, deferred or
 * cancelled is a place the institution no longer holds; either is remembered as unusable with the reason rather than
 * resolved to a half tuple or a standing it lost. The published view carries one row per registration, which is why
 * the latest reading of a code simply replaces the earlier one here as it does in the registers.
 */
final class PortalRegistrationIndex
{
    /** The published standing that means the learner holds the place the registration names. */
    private const string LIVE = 'registered';

    /** @var array<string, array{student: string, session: string}> */
    private array $usable = [];

    /** @var array<string, string> */
    private array $incomplete = [];

    private bool $built = false;

    public function __construct(private readonly PortalReader $reader) {}

    /**
     * The registration the export publishes for one code, in the portal's own codes, and only while it is standing.
     *
     * @return array{student: string, session: string}|null
     */
    public function registration(string $code): ?array
    {
        $this->build();

        return $this->usable[$code] ?? null;
    }

    /** Why a code answers no registration, in the words a receipt carries. */
    public function reason(string $code): string
    {
        $this->build();

        return $this->incomplete[$code] ?? 'the published registrations carry no registration named '.$code;
    }

    private function build(): void
    {
        if ($this->built) {
            return;
        }

        $this->built = true;
        foreach ($this->reader->rows('student_registrations') as $row) {
            $this->notice($row);
        }
    }

    private function notice(PortalRow $row): void
    {
        $code = $row->optional('registration_code') ?? '';
        if ($code === '') {
            return;
        }

        $standing = $row->optional('registration_status');
        if ($standing !== self::LIVE) {
            $this->incomplete[$code] = 'the portal marks the registration '.($standing ?: 'with no standing');
            unset($this->usable[$code]);

            return;
        }

        $tuple = [
            'student' => $row->optional('student_code') ?? '',
            'session' => $row->optional('academic_session_code') ?? '',
        ];

        if (in_array('', $tuple, true)) {
            $this->incomplete[$code] = 'the published registrations carry it without the learner and session it registers';
            unset($this->usable[$code]);

            return;
        }

        $this->usable[$code] = $tuple;
    }
}
