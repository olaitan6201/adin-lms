<?php

namespace App\Services\Quality;

use App\Enums\CourseCatalogueEvent;
use App\Enums\CurriculumStatus;
use App\Enums\PathwayCurriculumAuditAction;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class QualityReviewQueue
{
    private const LIMIT = 10;

    /** @return list<array<string, mixed>> */
    public function rows(User $actor): array
    {
        $rows = [...$this->curriculumRows(), ...$this->revisionRows(), ...$this->correctionRows($actor)];
        usort($rows, fn (array $a, array $b): int => strcmp($b['sort'], $a['sort']) ?: strcmp($a['key'], $b['key']));

        return array_values(array_map(function (array $row): array {
            unset($row['sort'], $row['key']);

            return $row;
        }, array_slice($rows, 0, self::LIMIT)));
    }

    private function curriculumRows(): array
    {
        $query = DB::table('curricula as c')
            ->leftJoin('programmes as p', 'p.id', '=', 'c.programme_id')
            ->leftJoin('academic_pathways as pathway', 'pathway.id', '=', 'c.academic_pathway_id')
            ->leftJoin('academic_programmes as programme', 'programme.id', '=', 'pathway.academic_programme_id')
            ->leftJoin('specializations as specialization', 'specialization.id', '=', 'pathway.specialization_id')
            ->where('c.status', CurriculumStatus::Reviewed)
            ->select(['c.id', 'c.academic_pathway_id', 'p.name as legacy_programme', 'programme.name as academic_programme',
                'specialization.name as specialization', 'c.version', 'c.framework_revision', 'c.updated_at']);
        $versions = $this->latest($query, 'curricula', 'c', PathwayCurriculumAuditAction::Reviewed->value);
        $rows = [];
        foreach ($versions as $version) {
            $programme = $version->academic_pathway_id === null ? $version->legacy_programme
                : $version->academic_programme.' · '.$version->specialization;
            $rows[] = [
                'programme' => $programme,
                'version' => (int) $version->version,
                'framework' => $version->framework_revision,
                'href' => $version->academic_pathway_id === null ? route('academics.curriculum.show', $version->id, false)
                    : route('admin.academic-core', ['section' => 'versions', 'version' => $version->id], false),
                'subject' => "Course structure change: {$programme} · v{$version->version}",
                'area' => 'Curriculum',
                'submittedBy' => $version->reviewer ?? 'Not recorded',
                'submitted' => $this->stamp($version->sort),
                'state' => 'Awaiting review',
                'sort' => (string) $version->sort,
                'key' => 'curricula:'.$version->id,
            ];
        }

        return $rows;
    }

    private function revisionRows(): array
    {
        $query = DB::table('course_revisions as r')->join('courses as c', 'c.id', '=', 'r.course_id')
            ->where('r.status', CurriculumStatus::Reviewed)
            ->select(['r.id', 'r.course_id', 'c.code', 'r.revision_number', 'r.updated_at']);
        $revisions = $this->latest($query, 'course_revisions', 'r', CourseCatalogueEvent::RevisionReviewed->value);
        $rows = [];
        foreach ($revisions as $revision) {
            $rows[] = [
                'programme' => $revision->code,
                'version' => (int) $revision->revision_number,
                'framework' => null,
                'href' => route('admin.academic-core', ['course' => $revision->course_id, 'revision' => $revision->id], false),
                'subject' => "Course outline revision: {$revision->code} · r{$revision->revision_number}",
                'area' => 'Catalogue',
                'submittedBy' => $revision->reviewer ?? 'Not recorded',
                'submitted' => $this->stamp($revision->sort),
                'state' => 'Awaiting review',
                'sort' => (string) $revision->sort,
                'key' => 'course_revisions:'.$revision->id,
            ];
        }

        return $rows;
    }

    private function correctionRows(User $actor): array
    {
        $updates = DB::table('placement_updates as pu')
            ->join('official_registrations as reg', 'reg.id', '=', 'pu.official_registration_id')
            ->join('students as s', 's.id', '=', 'reg.student_id')
            ->join('users as u', 'u.id', '=', 'pu.submitted_by')
            ->leftJoin('placement_acceptances as pa', 'pa.placement_update_id', '=', 'pu.id')
            ->whereNull('pa.id')->orderByDesc('pu.created_at')->orderBy('pu.id')
            ->select(['pu.id', 'pu.update_number', 'pu.created_at', 'u.full_name as submitted_by', 's.matric_number'])
            ->limit(self::LIMIT)->get();
        $rows = [];
        foreach ($updates as $update) {
            $rows[] = [
                'programme' => $update->matric_number,
                'version' => (int) $update->update_number,
                'framework' => null,
                'href' => $actor->can('review-placements') ? route('admin.placements.index', $update->id, false) : null,
                'subject' => "Student record correction: {$update->matric_number} · #{$update->update_number}",
                'area' => 'Records',
                'submittedBy' => $update->submitted_by,
                'submitted' => $this->stamp($update->created_at),
                'state' => 'Awaiting review',
                'sort' => (string) $update->created_at,
                'key' => 'placement_updates:'.$update->id,
            ];
        }

        return $rows;
    }

    private function latest(Builder $query, string $table, string $alias, string $action): iterable
    {
        $audit = DB::table('audit_logs as log')->select('log.id')->where('log.action', $action)
            ->where('log.subject_key', 'like', $table.':%')
            ->whereRaw("SUBSTR(log.subject_key, ?) = CAST({$alias}.id AS CHAR(36))", [strlen($table) + 2])
            ->orderByDesc('log.occurred_at')->orderByDesc('log.id')->limit(1);
        $query->selectSub($audit, 'review_id');

        return DB::query()->fromSub($query, 'subjects')
            ->leftJoin('audit_logs as review', 'review.id', '=', 'subjects.review_id')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'review.actor_id')
            ->select(['subjects.*', 'reviewer.full_name as reviewer'])
            ->selectRaw('COALESCE(review.occurred_at, subjects.updated_at) as sort')
            ->orderByDesc('sort')->orderBy('subjects.id')->limit(self::LIMIT)->get();
    }

    private function stamp(?string $moment): string
    {
        return $moment === null ? 'Not recorded' : Carbon::parse($moment)->format('d M Y');
    }
}
