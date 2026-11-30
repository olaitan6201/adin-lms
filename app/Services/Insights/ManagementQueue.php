<?php

namespace App\Services\Insights;

use App\Enums\Assessment\AssessmentEvent;
use App\Enums\Assessment\ModerationStatus;
use App\Enums\CurriculumStatus;
use App\Enums\DeliveryStatus;
use App\Enums\NotificationChannel;
use App\Enums\OfferingAuditAction;
use App\Enums\OfferingStatus;
use App\Enums\PermissionCode;
use App\Models\AuditLog;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ManagementQueue
{
    public function __construct(private ScopedAuthority $authority) {}

    public function forUser(User $user, bool $operations, bool $examOffice, ?Builder $offerings): Collection
    {
        $rows = collect();
        if (! $offerings && $operations) {
            $failures = NotificationDelivery::query()
                ->join('notifications as n', 'n.id', '=', 'notification_deliveries.notification_id')
                ->where('notification_deliveries.status', DeliveryStatus::Failed)
                ->where('notification_deliveries.channel', NotificationChannel::Email);
            $failed = (clone $failures)->count();
            if ($failed) {
                $rows->push([
                    'kind' => 'Delivery exception', 'title' => 'Failed notification deliveries', 'context' => "$failed failed",
                    'action' => 'Review failed emails', 'href' => route('community.delivery.failures', [], false),
                    'requester' => null, 'at' => $this->instant((clone $failures)->min('n.created_at')),
                ]);
            }
        }

        if ($examOffice) {
            $grades = DB::table('grades as g')->join('enrolments as e', 'e.id', '=', 'g.enrolment_id')
                ->join('offerings as o', 'o.id', '=', 'e.offering_id')
                ->when($offerings, fn ($q) => $q->whereIn('o.id', $offerings))
                ->where('g.moderation_status', ModerationStatus::Pending)->whereNull('g.published_at')
                ->whereNotExists(fn ($q) => $q->from('grades as later')->whereColumn('later.enrolment_id', 'g.enrolment_id')
                    ->whereColumn('later.revision', '>', 'g.revision'))
                ->orderBy('g.id')->limit(12)->get(['g.id', 'g.revision', 'o.external_offering_id']);
            $trail = $this->trail($grades->pluck('id')->map(fn ($id) => AuditLog::key('grades', $id)), AssessmentEvent::GradeCalculated);
            foreach ($grades as $grade) {
                $entry = $trail->get(AuditLog::key('grades', $grade->id));
                $rows->push([
                    'kind' => 'Result moderation', 'title' => $grade->external_offering_id, 'context' => "Revision {$grade->revision}",
                    'action' => 'Inspect grade evidence', 'href' => route('assessment.evidence', $grade->id, false),
                    'requester' => $entry->actor ?? null, 'at' => $this->instant($entry->occurred_at ?? null),
                ]);
            }
        }

        if (! $offerings && $this->authority->institutionAllows($user, PermissionCode::CurriculumApprove)) {
            $versions = DB::table('curricula as c')->join('programmes as p', 'p.id', '=', 'c.programme_id')
                ->whereNull('c.academic_pathway_id')
                ->where('c.status', CurriculumStatus::Reviewed)->orderBy('p.name')->orderBy('c.version')->limit(12)
                ->get(['c.id', 'p.name', 'c.version']);
            foreach ($versions as $v) {
                // A legacy catalogue records neither the reviewer nor the review time, so both stay unknown.
                $rows->push([
                    'kind' => 'Curriculum approval', 'title' => $v->name, 'context' => "Version {$v->version} · reviewed",
                    'action' => 'Review curriculum', 'href' => route('academics.curriculum.show', $v->id, false),
                    'requester' => null, 'at' => null,
                ]);
            }
        }

        if ($this->authority->institutionAllows($user, PermissionCode::OfferingsManage)) {
            $drafts = DB::table('offerings as o')->leftJoin('curriculum_courses as c', 'c.id', '=', 'o.curriculum_course_id')
                ->when($offerings, fn ($q) => $q->whereIn('o.id', $offerings))
                ->where('o.status', OfferingStatus::Draft)->orderBy('o.external_offering_id')->limit(12)
                ->get(['o.id', 'o.external_offering_id', 'c.title', 'o.created_at']);
            $trail = $this->trail($drafts->pluck('id')->map(fn ($id) => AuditLog::key('offerings', $id)), OfferingAuditAction::OfferingCreated);
            foreach ($drafts as $o) {
                $entry = $trail->get(AuditLog::key('offerings', $o->id));
                $rows->push([
                    'kind' => 'Draft offering', 'title' => $o->title ?? $o->external_offering_id, 'context' => $o->external_offering_id,
                    'action' => 'Prepare offering', 'href' => route('academics.delivery', ['offering' => $o->id], false).'#offering-'.$o->id,
                    'requester' => $entry->actor ?? null, 'at' => $this->instant($entry->occurred_at ?? $o->created_at),
                ]);
            }
        }

        return $rows->take(12)
            ->values()
            ->map(fn (array $row): array => $row + ['level' => $this->level($row['at'])]);
    }

    private function level(?string $at): string
    {
        if ($at === null) {
            return 'normal';
        }

        return Carbon::parse($at, 'UTC')->lt(now('UTC')->subDay()) ? 'high' : 'normal';
    }

    public function tools(User $user): array
    {
        $links = [];
        foreach ([
            [PermissionCode::RosterRead, 'Student directory', 'students.index'],
            [PermissionCode::AccountsManage, 'Account directory', 'accounts.index'],
            [PermissionCode::StaffManage, 'Staff directory', 'staff.index'],
            [PermissionCode::ExaminationsManage, 'Examinations office', 'assessment.office'],
            [PermissionCode::ComplianceRead, 'Curriculum catalogue', 'academics.curriculum.show'],
            [PermissionCode::OperationsManage, 'System operations', 'operations.index'],
            [PermissionCode::OperationsManage, 'Active sessions', 'security.sessions'],
            [PermissionCode::PrivacyManage, 'Privacy cases', 'operations.privacy'],
            [PermissionCode::PortabilityManage, 'Course exchange', 'operations.courses'],
        ] as [$permission, $label, $route]) {
            if ($this->authority->institutionAllows($user, $permission)) {
                $links[] = ['label' => $label, 'href' => route($route, [], false)];
            }
        }

        return $links;
    }

    /**
     * The recorded actor and moment of a queue source, newest entry winning per subject.
     *
     * @param  Collection<int, string>  $keys
     * @return Collection<string, object>
     */
    private function trail(Collection $keys, AssessmentEvent|OfferingAuditAction $action): Collection
    {
        if ($keys->isEmpty()) {
            return collect();
        }

        return DB::table('audit_logs as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.actor_id')
            ->whereIn('a.subject_key', $keys->all())
            ->where('a.action', $action->value)
            ->orderBy('a.occurred_at')
            ->get(['a.subject_key', 'a.occurred_at', 'u.full_name as actor'])
            ->keyBy('subject_key');
    }

    private function instant(?string $moment): ?string
    {
        return $moment === null ? null : Carbon::parse($moment, 'UTC')->toIso8601String();
    }
}
