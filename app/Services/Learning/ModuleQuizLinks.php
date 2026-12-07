<?php

namespace App\Services\Learning;

use App\Models\Module;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keeps the quizzes a lesson's manuscript links to. The manuscript editor writes
 * `` /courses/{offering}/learning#item-<uuid> `` links into the body, so the lesson body is the source and the
 * link table is rebuilt on every save. Only quiz items (exam-backed) of the same offering count.
 */
final class ModuleQuizLinks
{
    private const LINK = '~#item-([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})~i';

    public function sync(Module $module, ?string $body): void
    {
        $links = $this->linkedItemIds((string) $body);
        $quizzes = $links === [] ? [] : DB::table('assessment_items')
            ->join('gradebooks', 'gradebooks.id', '=', 'assessment_items.gradebook_id')
            ->join('examinations', 'examinations.item_id', '=', 'assessment_items.id')
            ->where('gradebooks.offering_id', $module->offering_id)
            ->whereIn('assessment_items.id', $links)
            ->pluck('assessment_items.id')
            ->all();

        DB::table('module_quizzes')->where('module_id', $module->id)->delete();

        if ($quizzes === []) {
            return;
        }

        DB::table('module_quizzes')->insert(array_map(fn (string $quiz): array => [
            'id' => (string) Str::uuid7(),
            'module_id' => $module->id,
            'assessment_item_id' => $quiz,
            'created_at' => now(),
            'updated_at' => now(),
        ], $quizzes));
    }

    /** @return list<string> */
    private function linkedItemIds(string $body): array
    {
        preg_match_all(self::LINK, $body, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[1])));
    }
}
