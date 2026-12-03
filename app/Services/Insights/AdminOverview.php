<?php

namespace App\Services\Insights;

use App\Enums\PermissionCode;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Support\Str;

final class AdminOverview
{
    public function __construct(
        private InsightScope $scope,
        private ScopedAuthority $authority,
        private AdminOverviewAcademics $academics,
        private AdminOverviewExaminations $examinations,
        private AdminOverviewTrends $trends,
        private AdminOverviewHealth $health,
        private ManagementQueue $management,
        private AdminOverviewActivity $activity,
    ) {}

    /** @param array{session?: string, term?: string} $filters */
    public function build(User $user, array $filters): array
    {
        $offerings = $this->scope->offerings($user, ReportAudience::Institution)
            ->reorder();
        $period = $this->academics->selectPeriod($offerings, $filters);
        $series = $this->trends->series(clone $offerings);
        $snapshot = $this->academics->snapshot(clone $offerings, $series, $period);
        $canManageExams = $this->authority->institutionAllows($user, PermissionCode::ExaminationsManage);
        $examinations = $canManageExams
            ? $this->examinations->summary(clone $offerings, $filters !== [])
            : ['bank' => [], 'exams' => [], 'subtitle' => 'Examination management access is required.', 'asOf' => now('UTC')];
        $delivery = $series['delivery'];
        $scope = $period['semester'] === null
            ? $period['session']
            : $period['session'].' '.Str::lower($period['semester']);

        return [
            'description' => "Delivery, compliance and service health across every faculty for the {$scope}.",
            'tiles' => $snapshot['tiles'],
            'enrolment' => [
                'session' => $period['session'],
                'subtitle' => 'Registered students at each month end',
                'labels' => $series['labels'],
                'periods' => $series['periods'],
                'values' => $series['enrolment'],
            ],
            'service' => $this->health->summary(),
            'approvals' => $this->management->forUser(
                $user,
                false,
                $canManageExams,
                $filters ? (clone $offerings)->select('o.id') : null,
            ),
            'examinations' => $examinations,
            'canManageExams' => $canManageExams,
            'delivery' => [
                'subtitle' => 'Published offerings, counted from the month they were approved',
                'labels' => $series['delivery_labels'],
                'periods' => $series['delivery_periods'],
                'values' => $series['delivery'],
                'live' => (int) end($delivery),
            ],
            'participation' => $snapshot['participation'],
            'activity' => $this->activity->recent(),
            'links' => [
                'reports' => route('insights.reports', $filters, false),
                'offerings' => $this->link($user, PermissionCode::OfferingsManage, 'admin.delivery', ['intake' => 1]),
                'structure' => $this->link($user, PermissionCode::AcademicsManage, 'admin.structure'),
            ],
        ];
    }

    /** @param array<string, scalar> $parameters */
    private function link(User $user, PermissionCode $permission, string $route, array $parameters = []): ?string
    {
        return $this->authority->institutionAllows($user, $permission)
            ? route($route, $parameters, false)
            : null;
    }
}
