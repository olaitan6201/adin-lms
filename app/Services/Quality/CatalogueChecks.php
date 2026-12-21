<?php

namespace App\Services\Quality;

use App\Enums\CurriculumStatus;
use App\Enums\OfferingStatus;
use App\Enums\QualityCheckCode;
use App\Enums\QualityCheckState;
use App\Models\CurriculumCourse;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Catalogue-side compliance rules. Every row is read from persisted curriculum records; a
 * rule that the schema cannot answer is not evaluated here.
 */
final class CatalogueChecks
{
    /** @return list<CheckRow> */
    public function rows(): array
    {
        return [...$this->courseOutlines(), ...$this->outcomeMappings(), ...$this->approvalTrail()];
    }

    /** @return list<CheckRow> */
    private function courseOutlines(): array
    {
        $entries = $this->approvedEntries(['cc.outline'])->orderBy('co.code')->orderBy('cc.id')->cursor();
        $rows = [];

        foreach ($entries as $entry) {
            $recorded = filled($entry->outline);
            $rows[] = new CheckRow(
                code: QualityCheckCode::CourseOutline,
                state: $recorded ? QualityCheckState::Pass : QualityCheckState::Fail,
                subjectKey: 'curriculum_courses:'.$entry->id,
                courseLabel: $entry->code,
                evidence: $recorded
                    ? "Outline recorded in catalogue v{$entry->version}"
                    : "No outline recorded in catalogue v{$entry->version}",
                ownerId: $entry->approved_by,
            );
        }

        return $rows;
    }

    /** @return list<CheckRow> */
    private function outcomeMappings(): array
    {
        $entries = $this->approvedEntries()
            ->selectSub($this->outcomeCount(), 'outcome_total')
            ->selectSub($this->mappedOutcomeCount(), 'mapped_total')
            ->selectSub($this->programmeOutcomeCount(), 'programme_total')
            ->orderBy('co.code')->orderBy('cc.id')->cursor();
        $rows = [];

        foreach ($entries as $entry) {
            [$state, $evidence] = $this->mappingResult($entry);
            $rows[] = new CheckRow(
                code: QualityCheckCode::OutcomeMapping,
                state: $state,
                subjectKey: 'curriculum_courses:'.$entry->id,
                courseLabel: $entry->code,
                evidence: $evidence,
                ownerId: $entry->approved_by,
            );
        }

        return $rows;
    }

    /**
     * A missing course outcome or a missing programme outcome is not a mapping failure: the
     * rule cannot conclude, so the check reports watch with the count that caused it.
     *
     * @return array{QualityCheckState, string}
     */
    private function mappingResult(object $entry): array
    {
        $outcomes = (int) $entry->outcome_total;
        $mapped = (int) $entry->mapped_total;

        if ($outcomes === 0) {
            return [QualityCheckState::Watch, 'No course outcomes recorded in the catalogue'];
        }

        if ((int) $entry->programme_total === 0) {
            return [QualityCheckState::Watch, "Catalogue v{$entry->version} records no programme outcomes"];
        }

        return [
            $mapped === $outcomes ? QualityCheckState::Pass : QualityCheckState::Fail,
            "{$mapped} of {$outcomes} outcomes mapped",
        ];
    }

    /** @return list<CheckRow> */
    private function approvalTrail(): array
    {
        $offerings = DB::table('offerings as o')
            ->join('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->join('courses as co', 'co.id', '=', 'cc.course_id')
            ->leftJoin('curricula as c', 'c.id', '=', 'cc.curriculum_id')
            ->where('o.status', OfferingStatus::Published)
            ->orderBy('co.code')->orderBy('o.id')
            ->select(['o.id', 'co.code', 'c.version', 'o.approved_by'])
            ->selectSub(CurriculumCourse::eligibleForDelivery()->select('id')->whereColumn('id', 'cc.id')
                ->where(fn ($query) => $query->whereNull('course_revision_id')
                    ->orWhereColumn('course_revision_id', 'o.taught_course_revision_id')), 'eligible_entry')
            ->cursor();
        $rows = [];

        foreach ($offerings as $offering) {
            $approved = $offering->eligible_entry !== null;
            $rows[] = new CheckRow(
                code: QualityCheckCode::ApprovalTrail,
                state: $approved ? QualityCheckState::Pass : QualityCheckState::Fail,
                subjectKey: 'offerings:'.$offering->id,
                courseLabel: $offering->code,
                evidence: $approved
                    ? "Catalogue v{$offering->version} and its taught revision meet delivery approval requirements"
                    : 'Catalogue approval evidence or the exact taught revision does not meet delivery requirements',
                ownerId: $offering->approved_by,
            );
        }

        return $rows;
    }

    /**
     * Curriculum courses that belong to an approved catalogue version.
     *
     * @param  list<string>  $columns  Additional real columns to carry out of the join.
     */
    private function approvedEntries(array $columns = []): QueryBuilder
    {
        return DB::table('curriculum_courses as cc')
            ->join('curricula as c', 'c.id', '=', 'cc.curriculum_id')
            ->join('courses as co', 'co.id', '=', 'cc.course_id')
            ->where('c.status', CurriculumStatus::Approved)
            ->select(array_merge(['cc.id', 'co.code', 'c.version', 'c.approved_by'], $columns));
    }

    private function outcomeCount(): QueryBuilder
    {
        return DB::table('course_outcomes as cso')->whereColumn('cso.curriculum_course_id', 'cc.id')->selectRaw('count(*)');
    }

    private function mappedOutcomeCount(): QueryBuilder
    {
        return $this->outcomeCount()->whereExists(fn ($query) => $query->from('outcome_mappings as om')
            ->whereColumn('om.course_outcome_id', 'cso.id'));
    }

    private function programmeOutcomeCount(): QueryBuilder
    {
        return DB::table('programme_outcomes as pro')->whereColumn('pro.curriculum_id', 'c.id')->selectRaw('count(*)');
    }
}
