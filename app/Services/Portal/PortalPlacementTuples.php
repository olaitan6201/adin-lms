<?php

namespace App\Services\Portal;

use App\Models\EntryCohort;
use App\Models\ProgrammeLevel;
use App\Models\Student;
use App\Services\Academics\PlacementCsvRow;

/**
 * The placement tuple one published registration states, read on the codes the portal itself carries.
 *
 * A registration row names its parts by portal code, and two of those parts are not held under the code the row
 * carries. A session is recorded under the label the institution spells its year with, and a pathway under the
 * specialization and programme it is a variant of, so neither register can be reached from `academic_session_code`
 * or `pathway_code` without this application guessing at the key — and a guess that lands on a different record
 * would pin a learner to the wrong year or the wrong track. The receipts a finished load left name the record the
 * feed actually placed for that code, which is what makes the reading a record of the load rather than a re-derivation.
 *
 * A learner, a cohort and a programme's level of study are held under the published code itself, so the register
 * answers for those directly. The level is the one a programme carries rather than the year of study a learner row
 * names, because a placement is pinned through the programme's own stages. A part nothing answers stops the tuple:
 * a handover that placed a record it cannot name would leave a registrar reviewing a placement that points nowhere.
 */
final class PortalPlacementTuples
{
    public function __construct(
        private readonly PortalPlacedTargets $targets,
    ) {}

    /**
     * The tuple the row states, or the parts of it left for an officer.
     *
     * @return array{0: ?PlacementCsvRow, 1: ?string}
     */
    public function resolve(PortalRow $row): array
    {
        $code = $row->optional('registration_code');
        if (! PlacementCsvRow::validIdentity($code)) {
            $numbered = $code === null ? 'no code at all' : 'the code '.$code;

            return [null, 'student_registrations: a row numbered '.$numbered.' is not a registration these records'
                .' hold, so an officer names it before it is reviewed.'];
        }

        $learner = $row->optional('student_code');
        $session = $row->optional('academic_session_code');
        $pathway = $row->optional('pathway_code');
        $cohort = $row->optional('cohort_code');
        $programme = $row->optional('programme_code');
        $level = $row->optional('level_code');
        $start = $row->optional('effective_from');

        $parts = [
            'learner' => ['code' => $learner, 'id' => $this->learner($learner)],
            'session' => ['code' => $session, 'id' => $this->placed('academic_sessions', 'session_code', $session)],
            'pathway' => ['code' => $pathway, 'id' => $this->placed('programme_pathways', 'pathway_code', $pathway)],
            'cohort' => ['code' => $cohort, 'id' => $this->cohort($cohort)],
            'level' => ['code' => $level, 'id' => $this->stage($programme, $level)],
            'start' => ['code' => $start, 'id' => $start],
        ];

        $unfound = $this->unfound($parts);
        if ($unfound !== []) {
            return [null, $row->label().': nothing in these registers answers '.implode(', ', $unfound)
                .', so the tuple is left for an officer to place.'];
        }

        return [PlacementCsvRow::snapshot($code, $parts['learner']['id'], $parts['pathway']['id'],
            $parts['session']['id'], $parts['cohort']['id'], $parts['level']['id'], $parts['start']['id']), null];
    }

    /**
     * The learner the feed has already placed, answered on the portal's own code: a placement belongs to a person
     * these registers hold, and the people pass is what puts them here.
     */
    private function learner(?string $code): ?string
    {
        return $code === null ? null : Student::query()->where('external_student_id', $code)->value('external_student_id');
    }

    /**
     * The parts nothing answers, each named with the portal's own value where the row publishes one.
     *
     * @param  array<string, array{code: ?string, id: ?string}>  $parts
     * @return list<string>
     */
    private function unfound(array $parts): array
    {
        $missing = [];
        foreach ($parts as $part => $found) {
            if ($found['id'] === null) {
                $missing[] = $part.($found['code'] === null ? '' : ' '.$found['code']);
            }
        }

        return $missing;
    }

    /**
     * The register row one portal record's receipt names, for a record this application keys on something other
     * than the code a registration carries. A record the load reported instead of placing answers as nothing.
     */
    private function placed(string $view, string $column, ?string $code): ?string
    {
        return $code === null ? null : $this->targets->target($view, [$column => $code]);
    }

    private function cohort(?string $code): ?string
    {
        return $code === null ? null : EntryCohort::query()->where('code', $code)->value('id');
    }

    /** The level of study the programme itself carries under the published level code. */
    private function stage(?string $programme, ?string $level): ?string
    {
        if ($programme === null || $level === null) {
            return null;
        }

        return ProgrammeLevel::query()
            ->join('academic_programmes', 'academic_programmes.id', '=', 'programme_levels.academic_programme_id')
            ->where('academic_programmes.code', $programme)
            ->where('programme_levels.code', $level)
            ->value('programme_levels.id');
    }
}
