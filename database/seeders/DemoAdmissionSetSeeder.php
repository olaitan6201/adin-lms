<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\User;
use App\Services\Assessment\ComponentPresets;
use App\Services\Assessment\GradeBoundaryScale;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Places every demo learner on the admission set for their programme and level, and saves the
 * institution A–F scale on each set so the prototype courses can be set for grading.
 */
final class DemoAdmissionSetSeeder extends Seeder
{
    public function __construct(private readonly GradeBoundaryScale $scale) {}

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }
        if (DB::table('entry_cohorts')->where('code', 'like', '2026-%')->exists()) {
            return;
        }

        $officer = (string) DB::table('users')->where('email', 'officer@demo.example.test')->value('id');
        $session = DB::table('academic_sessions')->where('label', '2026/2027')->first(['id', 'starts_on']);
        if ($officer === '' || $session === null) {
            return;
        }

        DB::transaction(function () use ($officer, $session): void {
            $cohorts = $this->cohorts($officer, (string) $session->id, (string) $session->starts_on);
            $this->place($officer, (string) $session->id, (string) $session->starts_on, $cohorts);
            $this->saveScales($officer, (string) $session->id, $cohorts);
        });
    }

    /** @return array<string, array{cohort: string, pathway: string, level: string, decision: string}> */
    private function cohorts(string $officer, string $session, string $startsOn): array
    {
        $pairs = DB::table('student_sessions as ss')
            ->join('programmes as p', 'p.id', '=', 'ss.programme_id')
            ->join('academic_levels as l', 'l.id', '=', 'ss.level_id')
            ->where('ss.session_id', $session)
            ->distinct()
            ->orderBy('p.code')
            ->orderBy('l.label')
            ->get(['p.code', 'p.name', 'l.label']);

        $records = [];
        foreach ($pairs as $pair) {
            $academic = (string) DB::table('academic_programmes')->where('code', $pair->code)->value('id');
            $level = (string) DB::table('programme_levels')
                ->where('academic_programme_id', $academic)
                ->where('code', $pair->label)
                ->value('id');
            $curriculum = DB::table('curricula as c')
                ->join('academic_pathways as pathway', 'pathway.id', '=', 'c.academic_pathway_id')
                ->where('pathway.academic_programme_id', $academic)
                ->orderByRaw("case when c.status = 'approved' then 0 else 1 end")
                ->orderByDesc('c.version')
                ->first(['c.id', 'c.academic_pathway_id']);
            if ($academic === '' || $level === '' || $curriculum === null) {
                continue;
            }

            $code = '2026-'.$pair->code.'-'.$pair->label;
            $cohort = $this->insert('entry_cohorts', [
                'code' => $code,
                'label' => '2026 intake · '.$pair->name.' '.$pair->label,
            ]);
            $decision = $this->insert('curriculum_adoption_decisions', [
                'academic_pathway_id' => $curriculum->academic_pathway_id,
                'academic_session_id' => $session,
                'entry_cohort_id' => $cohort,
                'curriculum_id' => $curriculum->id,
                'decision_reference' => 'ADM-'.$code,
                'approved_by' => $officer,
                'reason' => 'Prototype admission for the 2026/2027 session.',
                'recorded_at' => Carbon::parse($startsOn)->setTime(8, 0)->toDateTimeString(),
            ]);
            $records[$pair->code.'|'.$pair->label] = [
                'cohort' => $cohort,
                'pathway' => (string) $curriculum->academic_pathway_id,
                'level' => $level,
                'decision' => $decision,
            ];
        }

        return $records;
    }

    /** @param array<string, array{cohort: string, pathway: string, level: string, decision: string}> $cohorts */
    private function place(string $officer, string $session, string $startsOn, array $cohorts): void
    {
        $learners = DB::table('student_sessions as ss')
            ->join('programmes as p', 'p.id', '=', 'ss.programme_id')
            ->join('academic_levels as l', 'l.id', '=', 'ss.level_id')
            ->join('students as s', 's.id', '=', 'ss.student_id')
            ->where('ss.session_id', $session)
            ->orderBy('s.external_student_id')
            ->get(['s.id as student', 's.external_student_id as reference', 'p.code', 'l.label']);

        $at = Carbon::parse($startsOn)->setTime(8, 0);
        $rows = ['official_registrations' => [], 'placement_updates' => [], 'placement_acceptances' => []];
        foreach ($learners as $learner) {
            $cohort = $cohorts[$learner->code.'|'.$learner->label] ?? null;
            if ($cohort === null) {
                continue;
            }
            $registration = (string) Str::uuid7();
            $update = (string) Str::uuid7();
            $rows['official_registrations'][] = [
                'id' => $registration,
                'registration_code' => 'REG-'.$learner->reference,
                'registration_key' => hash('sha256', 'prototype:'.$learner->student),
                'student_id' => $learner->student,
                'created_at' => $at,
                'updated_at' => $at,
            ];
            $rows['placement_updates'][] = [
                'id' => $update,
                'official_registration_id' => $registration,
                'update_number' => 1,
                'academic_pathway_id' => $cohort['pathway'],
                'academic_session_id' => $session,
                'entry_cohort_id' => $cohort['cohort'],
                'programme_level_id' => $cohort['level'],
                'effective_on' => $startsOn,
                'submitted_by' => $officer,
                'created_at' => $at,
                'updated_at' => $at,
            ];
            $rows['placement_acceptances'][] = [
                'id' => (string) Str::uuid7(),
                'placement_update_id' => $update,
                'curriculum_adoption_decision_id' => $cohort['decision'],
                'approved_by' => $officer,
                'approved_at' => $at,
                'effective_at' => $at,
                'approval_note' => 'Admitted for the 2026/2027 session.',
                'created_at' => $at,
                'updated_at' => $at,
            ];
        }

        foreach ($rows as $table => $values) {
            foreach (array_chunk($values, 400) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
    }

    /** @param array<string, array{cohort: string, pathway: string, level: string, decision: string}> $cohorts */
    private function saveScales(string $officer, string $session, array $cohorts): void
    {
        if ($cohorts === []) {
            return;
        }

        $actor = User::findOrFail($officer);
        $set = AcademicSession::findOrFail($session);
        if ($this->scale->setSnapshot($set)['version'] === null) {
            $this->scale->saveSet($actor, $set, ComponentPresets::boundaries());
        }
    }

    /** @param array<string, mixed> $attributes */
    private function insert(string $table, array $attributes): string
    {
        $id = (string) Str::uuid7();
        DB::table($table)->insert(['id' => $id] + $attributes + ['created_at' => now(), 'updated_at' => now()]);

        return $id;
    }
}
