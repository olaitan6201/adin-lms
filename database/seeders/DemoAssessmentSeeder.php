<?php

namespace Database\Seeders;

use App\Models\Offering;
use App\Services\Assessment\AdmissionSets;
use App\Services\Assessment\GradeBoundaryScale;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Examination readiness, the objective question bank, backup evidence and the
 * audit trail shown on the prototype dashboard. Every row is an ordinary
 * domain record; the dashboard derives its counts from them.
 */
final class DemoAssessmentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }
        if (DB::table('assessment_items')->where('title', 'ACC301 mid-term')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $officer = DB::table('users')->where('email', 'officer@demo.example.test')->first();
            [$midTerm] = $this->examinations($officer->id);
            $this->bank($midTerm->course);
            $this->backups();
            $this->activity($officer->id);
        });
    }

    /** @return array{0: object, 1: object} */
    private function examinations(string $officer): array
    {
        $offerings = DB::table('offerings as o')->join('curriculum_courses as c', 'c.id', '=', 'o.curriculum_course_id')
            ->whereIn('o.external_offering_id', ['PROTO-ACC301-2026-1', 'PROTO-ACC302-2026-1'])
            ->get(['o.id', 'c.course_id as course', 'o.external_offering_id'])
            ->keyBy('external_offering_id');
        // Relative windows keep both prototype examinations upcoming whenever the demo runs.
        $papers = [
            ['PROTO-ACC301-2026-1', 'ACC301 mid-term', now('UTC')->addDays(2)->setTime(9, 0)->toDateTimeString()],
            ['PROTO-ACC302-2026-1', 'ACC302 final', now('UTC')->addDays(9)->setTime(9, 0)->toDateTimeString()],
        ];
        $created = [];

        foreach ($papers as [$reference, $title, $opens]) {
            $offering = $offerings[$reference];
            $policy = $this->insert('grading_policies', [
                'offering_id' => $offering->id, 'created_by' => $officer, 'name' => "{$title} policy",
                'version' => 1, 'rounding_rule' => 'half_up',
            ]);
            $this->pinSets($policy, $offering->id);
            $book = $this->insert('gradebooks', ['offering_id' => $offering->id, 'policy_id' => $policy]);
            $item = $this->insert('assessment_items', [
                'gradebook_id' => $book, 'title' => $title, 'kind' => 'exam',
                'weight_percent' => 50, 'maximum_score' => 100,
            ]);
            $this->insert('examinations', [
                'item_id' => $item, 'opens_at' => $opens, 'closes_at' => Carbon::parse($opens)->addHours(2)->toDateTimeString(),
                'duration_seconds' => 7200, 'max_attempts' => 1, 'shuffle_options' => false,
            ]);
            $created[] = (object) ['course' => $offering->course, 'reference' => $reference];
        }

        return $created;
    }

    /**
     * Pins the saved scale of every admission set in the roster onto the policy, so the prototype
     * gradebooks read their bands through the same per-set boundary rows a real activation writes.
     */
    private function pinSets(string $policy, string $offeringId): void
    {
        $roster = app(AdmissionSets::class)->forOffering(Offering::findOrFail($offeringId));
        $scale = app(GradeBoundaryScale::class);
        $versions = [];

        foreach ($roster['sets'] as $set) {
            $snapshot = $scale->effective($set, $roster['sessions'][$set->id] ?? null);
            if ($snapshot['version'] === null) {
                continue;
            }

            $versions[$set->id] = $snapshot['version'];
            foreach ($snapshot['boundaries'] as $boundary) {
                $this->insert('grade_boundaries', [
                    'policy_id' => $policy,
                    'entry_cohort_id' => $set->id,
                    'minimum_percent' => $boundary['minimum'],
                    'grade' => $boundary['grade'],
                    'points' => $boundary['points'],
                ]);
            }
        }

        if ($versions !== []) {
            DB::table('grading_policies')->where('id', $policy)->update([
                'grade_scale_version' => reset($versions),
                'scale_versions' => json_encode($versions, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        }
    }

    private function bank(string $course): void
    {
        $bank = $this->insert('question_banks', ['course_id' => $course, 'topic' => 'Mid-term objective bank']);
        $kinds = array_merge(array_fill(0, 70, 'mcq'), array_fill(0, 28, 'true_false'), array_fill(0, 12, 'gap_fill'),
            array_fill(0, 8, 'matching'), array_fill(0, 42, 'short_answer'), array_fill(0, 24, 'essay'));
        foreach ($kinds as $index => $kind) {
            $question = $this->insert('questions', ['bank_id' => $bank]);
            $this->insert('question_versions', [
                'question_id' => $question, 'revision' => 1, 'kind' => $kind,
                'prompt' => 'Question '.($index + 1).' checks the concept taught this week.',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function backups(): void
    {
        foreach (range(0, 52) as $offset) {
            $at = Carbon::parse(now('UTC')->format('Y-m-d'))->subDays(52 - $offset)->setTime(2, 0);
            $this->insert('audit_logs', [
                'actor_id' => null, 'action' => 'operations.backup_evidence',
                'subject_key' => 'nightly-'.$at->format('Ymd'),
                'details' => json_encode(['outcome' => $offset === 0 ? 'failed' : 'snapshot']),
                'occurred_at' => $at->toDateTimeString(),
            ]);
        }
    }

    private function activity(string $officer): void
    {
        $lecturer = DB::table('users')->where('email', 'prototype.lecturer.001@demo.example.test')->value('id');
        $rows = [
            [$officer, 'delivery.offering.published', 'published the ACC301 mid-term examination window', 5],
            [$officer, 'academics.curriculum.approved', 'approved the BSc Accounting curriculum version 1', 16],
            [$lecturer, 'assessment.marking.published', 'released marking guidance for ACC302 coursework', 28],
            [$officer, 'delivery.offering.created', 'created the Modern Poetry draft offering', 42],
            [$lecturer, 'learning.module.published', 'published Week 3 of Biological Sciences 101', 58],
            [$officer, 'operations.backup_evidence', 'recorded the nightly backup verification receipt', 74],
            [$officer, 'accounts.role.granted', 'granted the examinations officer role', 88],
            [$lecturer, 'learning.attendance.recorded', 'completed the attendance register for ACC302', 100],
        ];
        foreach ($rows as [$actor, $action, $message, $minutes]) {
            $this->insert('audit_logs', [
                'actor_id' => $actor, 'action' => $action, 'subject_key' => 'prototype:'.$action,
                'details' => json_encode(['message' => $message]), 'occurred_at' => now()->subMinutes($minutes),
            ]);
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
