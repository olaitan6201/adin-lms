<?php

namespace App\Services\Quality;

use App\Enums\CourseCatalogueEvent;
use App\Enums\CurriculumStatus;
use App\Enums\PathwayCurriculumAuditAction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Structures and record corrections submitted for a decision. Submission is proven by the
 * audit row the review step wrote; where no reviewer is recorded the desk says so rather than
 * guessing one.
 */
final class QualityReviewQueue
{
    private const LIMIT = 10;

    /** @return list<array<string, mixed>> */
    public function rows(User $actor): array
    {
        $rows = [...$this->curriculumRows(), ...$this->revisionRows(), ...$this->correctionRows($actor)];

        usort($rows, fn (array $a, array $b): int => strcmp((string) $b['sort'], (string) $a['sort']));

        return array_values(array_map(function (array $row): array {
            unset($row['sort']);

            return $row;
        }, array_slice($rows, 0, self::LIMIT)));
    }

    /**
     * Legacy structures awaiting a decision. A curriculum already projected onto an academic
     * pathway is reviewed on that pathway's desk, so the legacy queue must not list it twice.
     *
     * @return list<array<string, mixed>>
     */
    private function curriculumRows(): array
    {
        $versions = DB::table('curricula as c')
            ->join('programmes as p', 'p.id', '=', 'c.programme_id')
            ->where('c.status', CurriculumStatus::Reviewed)
            ->whereNull('c.academic_pathway_id')
            ->orderBy('p.name')->orderByDesc('c.version')
            ->select(['c.id', 'p.name as programme', 'c.version', 'c.framework_revision', 'c.updated_at'])
            ->limit(self::LIMIT)->get();
        $reviewed = $this->reviewers('curricula', $versions->pluck('id')->all(), PathwayCurriculumAuditAction::Reviewed->value);
        $rows = [];

        foreach ($versions as $version) {
            $entry = $reviewed[$version->id] ?? null;

            $rows[] = [
                'programme' => $version->programme,
                'version' => (int) $version->version,
                'framework' => $version->framework_revision,
                'href' => route('academics.curriculum.show', $version->id, false),
                'subject' => "Course structure change: {$version->programme} · v{$version->version}",
                'area' => 'Curriculum',
                'submittedBy' => $entry['name'] ?? 'Not recorded',
                'submitted' => $this->stamp($entry['at'] ?? ($version->updated_at === null ? null : (string) $version->updated_at)),
                'state' => 'Awaiting review',
                'sort' => (string) ($entry['at'] ?? $version->updated_at ?? ''),
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function revisionRows(): array
    {
        $revisions = DB::table('course_revisions as r')
            ->join('courses as c', 'c.id', '=', 'r.course_id')
            ->where('r.status', CurriculumStatus::Reviewed)
            ->orderBy('c.code')->orderByDesc('r.revision_number')
            ->select(['r.id', 'r.course_id', 'c.code', 'r.revision_number', 'r.updated_at'])
            ->limit(self::LIMIT)->get();
        $reviewed = $this->reviewers('course_revisions', $revisions->pluck('id')->all(), CourseCatalogueEvent::RevisionReviewed->value);
        $rows = [];

        foreach ($revisions as $revision) {
            $entry = $reviewed[$revision->id] ?? null;
            $sort = $entry['at'] ?? $revision->updated_at ?? null;

            $rows[] = [
                'programme' => $revision->code,
                'version' => (int) $revision->revision_number,
                'framework' => null,
                'href' => route('admin.academic-core', ['course' => $revision->course_id], false),
                'subject' => "Course outline revision: {$revision->code} · r{$revision->revision_number}",
                'area' => 'Catalogue',
                'submittedBy' => $entry['name'] ?? 'Not recorded',
                'submitted' => $this->stamp($sort === null ? null : (string) $sort),
                'state' => 'Awaiting review',
                'sort' => (string) $sort,
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function correctionRows(User $actor): array
    {
        $updates = DB::table('placement_updates as pu')
            ->join('official_registrations as reg', 'reg.id', '=', 'pu.official_registration_id')
            ->join('students as s', 's.id', '=', 'reg.student_id')
            ->join('users as u', 'u.id', '=', 'pu.submitted_by')
            ->leftJoin('placement_acceptances as pa', 'pa.placement_update_id', '=', 'pu.id')
            ->whereNull('pa.id')
            ->orderByDesc('pu.created_at')->orderBy('pu.id')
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
                'submitted' => $this->stamp((string) $update->created_at),
                'state' => 'Awaiting review',
                'sort' => (string) $update->created_at,
            ];
        }

        return $rows;
    }

    /**
     * The reviewer recorded against the subject's review action, newest kept.
     *
     * @param  list<string>  $ids
     * @return array<string, array{name: string, at: string}>
     */
    private function reviewers(string $table, array $ids, string $action): array
    {
        if ($ids === []) {
            return [];
        }

        $keys = array_map(fn (string $id): string => $table.':'.$id, $ids);

        return DB::table('audit_logs as log')
            ->join('users as u', 'u.id', '=', 'log.actor_id')
            ->whereIn('log.subject_key', $keys)
            ->where('log.action', $action)
            ->orderBy('log.occurred_at')->orderBy('log.id')
            ->get(['log.subject_key', 'log.occurred_at', 'u.full_name'])
            ->mapWithKeys(fn (object $row): array => [substr($row->subject_key, strlen($table) + 1) => [
                'name' => (string) $row->full_name,
                'at' => (string) $row->occurred_at,
            ]])->all();
    }

    private function stamp(?string $moment): string
    {
        return $moment === null ? 'Not recorded' : Carbon::parse($moment)->format('d M Y');
    }
}
