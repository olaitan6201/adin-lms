<?php

namespace App\Services\Quality;

use App\Enums\OfferingStatus;
use App\Enums\QualityCheckCode;
use App\Enums\QualityCheckState;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Delivery-side compliance rules: staffing, openable lesson content and assessment weighting.
 * Every count is read from persisted offering records, grouped once per rule.
 */
final class DeliveryChecks
{
    /** @return list<CheckRow> */
    public function rows(): array
    {
        $offerings = $this->publishedOfferings();

        return [...$this->instructorAllocations($offerings), ...$this->teachingMaterials($offerings), ...$this->assessmentPlans()];
    }

    /**
     * @param  list<object{offering_id: string, code: string, approved_by: string|null}>  $offerings
     * @return list<CheckRow>
     */
    private function instructorAllocations(array $offerings): array
    {
        $allocated = $this->groupedCount(DB::table('teaching_allocations as source'), 'source.offering_id');
        $lecturers = $this->firstLecturerUsers();
        $rows = [];

        foreach ($offerings as $offering) {
            $instructors = (int) ($allocated[$offering->offering_id] ?? 0);
            $rows[] = new CheckRow(
                code: QualityCheckCode::InstructorAllocation,
                state: $instructors > 0 ? QualityCheckState::Pass : QualityCheckState::Fail,
                subjectKey: 'offerings:'.$offering->offering_id,
                courseLabel: $offering->code,
                evidence: $instructors > 0
                    ? $instructors.' instructor'.($instructors === 1 ? '' : 's').' allocated to the offering'
                    : 'No instructor allocated',
                ownerId: $lecturers[$offering->offering_id] ?? $offering->approved_by,
            );
        }

        return $rows;
    }

    /**
     * @param  list<object{offering_id: string, code: string, approved_by: string|null}>  $offerings
     * @return list<CheckRow>
     */
    private function teachingMaterials(array $offerings): array
    {
        $attached = $this->groupedCount($this->materials(), 'module.offering_id');
        $openable = $this->groupedCount($this->materials(openable: true), 'module.offering_id');
        $rows = [];

        foreach ($offerings as $offering) {
            $total = (int) ($attached[$offering->offering_id] ?? 0);
            $stored = (int) ($openable[$offering->offering_id] ?? 0);
            $rows[] = new CheckRow(
                code: QualityCheckCode::TeachingMaterials,
                state: $this->materialState($total, $stored),
                subjectKey: 'offerings:'.$offering->offering_id,
                courseLabel: $offering->code,
                evidence: $this->materialEvidence($total, $stored),
                ownerId: $offering->approved_by,
            );
        }

        return $rows;
    }

    private function materialState(int $total, int $stored): QualityCheckState
    {
        if ($total === 0) {
            return QualityCheckState::Watch;
        }

        return $stored === $total ? QualityCheckState::Pass : QualityCheckState::Fail;
    }

    private function materialEvidence(int $total, int $stored): string
    {
        if ($total === 0) {
            return 'No lesson material is attached to this offering';
        }

        $outstanding = $total - $stored;

        return $outstanding === 0
            ? "All {$total} materials open a stored version"
            : "{$outstanding} of {$total} materials have no file, link or text version";
    }

    /** @return list<CheckRow> */
    private function assessmentPlans(): array
    {
        $policies = $this->policyWeights();
        $authors = DB::table('grading_policies')->pluck('created_by', 'id');
        $rows = [];

        foreach ($policies as $policy) {
            $weight = round((float) $policy->weight_total, 4);
            $rows[] = new CheckRow(
                code: QualityCheckCode::AssessmentPlan,
                state: abs($weight - 100) < 0.01 ? QualityCheckState::Pass : QualityCheckState::Fail,
                subjectKey: 'gradebooks:'.$policy->gradebook_id,
                courseLabel: $policy->code,
                evidence: 'Weights total '.$this->percent($weight).' per cent across '.$policy->item_total.' items',
                ownerId: $authors[$policy->policy_id] ?? null,
            );
        }

        return $rows;
    }

    /** @return Collection<string, object> */
    private function policyWeights(): Collection
    {
        return DB::table('gradebooks as g')
            ->join('offerings as o', 'o.id', '=', 'g.offering_id')
            ->join('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->join('courses as c', 'c.id', '=', 'cc.course_id')
            ->join('grading_policy_items as pi', 'pi.policy_id', '=', 'g.policy_id')
            ->where('o.status', OfferingStatus::Published)
            ->groupBy(['g.id', 'g.policy_id', 'c.code'])
            ->orderBy('c.code')->orderBy('g.id')
            ->selectRaw('g.id as gradebook_id, g.policy_id as policy_id, c.code as code, sum(pi.weight_percent) as weight_total, count(*) as item_total')
            ->get()->keyBy('gradebook_id');
    }

    private function percent(float $weight): string
    {
        return rtrim(rtrim(number_format($weight, 2, '.', ''), '0'), '.') ?: '0';
    }

    /** @return Collection<string, int> */
    private function groupedCount(QueryBuilder $source, string $group): Collection
    {
        return $source->groupBy($group)->selectRaw("count(*) as aggregate, {$group} as grouped_id")->pluck('aggregate', 'grouped_id');
    }

    private function materials(bool $openable = false): QueryBuilder
    {
        $materials = DB::table('learning_materials as source')->join('modules as module', 'module.id', '=', 'source.module_id');

        if (! $openable) {
            return $materials;
        }

        return $materials->whereExists(fn ($query) => $query->from('material_versions as mv')
            ->whereColumn('mv.material_id', 'source.id')
            ->where(fn ($open) => $open->whereNotNull('mv.file_id')
                ->orWhereNotNull('mv.body')
                ->orWhereNotNull('mv.external_url')));
    }

    /** @return Collection<string, string> offering id => first allocated lecturer account */
    private function firstLecturerUsers(): Collection
    {
        $ranked = DB::table('teaching_allocations as allocation')
            ->join('lecturers as l', 'l.id', '=', 'allocation.lecturer_id')
            ->select('allocation.offering_id', 'l.user_id')
            ->selectRaw('row_number() over (partition by allocation.offering_id order by allocation.lecturer_id) as newest');

        return DB::query()->fromSub($ranked, 'crown')
            ->where('crown.newest', 1)
            ->pluck('crown.user_id', 'crown.offering_id');
    }

    /** @return list<object{offering_id: string, code: string, approved_by: string|null}> */
    private function publishedOfferings(): array
    {
        return DB::table('offerings as o')
            ->join('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->join('courses as c', 'c.id', '=', 'cc.course_id')
            ->where('o.status', OfferingStatus::Published)
            ->orderBy('c.code')->orderBy('o.id')
            ->select(['o.id as offering_id', 'c.code', 'o.approved_by'])
            ->get()->all();
    }
}
