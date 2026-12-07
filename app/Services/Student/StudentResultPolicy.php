<?php

namespace App\Services\Student;

use App\Enums\Assessment\ItemKind;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * The assessment arms of the grading policy the learner's published grades were computed under.
 *
 * Every percentage is the sum of the frozen `grading_policy_items.weight_percent` values behind that
 * arm, never the copy on the page. When the learner's released grades span several policies, an arm
 * is only stated while those policies agree on it; a disagreement reads as no figure.
 */
final class StudentResultPolicy
{
    /** The arm each item kind feeds, mirroring the columns StudentGradeInputs releases. */
    private const ARMS = [
        ItemKind::Assignment->value => 'ca',
        ItemKind::Attendance->value => 'ca',
        ItemKind::Continuous->value => 'ca',
        ItemKind::Manual->value => 'mid',
        ItemKind::Exam->value => 'final',
    ];

    /**
     * The wording each arm carries on the score sheet, in the order the sheet presents them. A note is the
     * words that follow the weight, so the page joins them as written and adds no grammar of its own.
     */
    private const LABELS = [
        'ca' => ['arm' => 'Continuous assessment', 'note' => 'of each course'],
        'mid' => ['arm' => 'Mid-term', 'note' => ''],
        'final' => ['arm' => 'Final examination', 'note' => 'and is moderated before release'],
    ];

    private const DASH = '—';

    /**
     * @param  list<string>  $policyIds  The policies behind this learner's released grades.
     * @return list<array{arm: string, weight: string, note: string}>
     */
    public function build(array $policyIds): array
    {
        $shares = $this->shares($policyIds);

        $rows = [];
        foreach (self::LABELS as $column => $label) {
            $weights = array_values(array_unique($shares[$column] ?? []));
            if ($weights === []) {
                continue;
            }

            $rows[] = [
                'arm' => $label['arm'],
                'weight' => count($weights) === 1 ? $weights[0] : self::DASH,
                'note' => $label['note'],
            ];
        }

        return $rows;
    }

    /**
     * One weight string per policy that carries each arm, so two policies disagreeing is visible.
     *
     * @param  list<string>  $policyIds
     * @return array<string, list<string>> Arm => the per-policy weight strings, two decimals as stored.
     */
    private function shares(array $policyIds): array
    {
        if ($policyIds === []) {
            return [];
        }

        $items = DB::table('grading_policy_items')
            ->whereIn('policy_id', $policyIds)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['policy_id', 'kind', 'weight_percent']);

        $totals = [];
        foreach ($items as $item) {
            $column = self::ARMS[$item->kind] ?? null;

            if ($column === null) {
                continue;
            }

            $key = $item->policy_id.'|'.$column;
            $prior = $totals[$key][1] ?? BigRational::zero();
            $totals[$key] = [$column, $prior->plus(BigRational::of((string) $item->weight_percent))];
        }

        $shares = [];
        foreach ($totals as [$column, $weight]) {
            $shares[$column][] = self::shown($weight);
        }

        return $shares;
    }

    private static function shown(BigRational $weight): string
    {
        return (string) $weight->toScale(2, RoundingMode::HalfUp);
    }
}
