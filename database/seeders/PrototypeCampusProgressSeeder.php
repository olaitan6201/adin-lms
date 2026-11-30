<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Lesson completions for the prototype campus. The completion records drive
 * both material coverage and faculty participation; neither value is stored.
 */
final class PrototypeCampusProgressSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }
        if (DB::table('lesson_progress')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $offerings = DB::table('offerings as o')->join('curriculum_courses as c', 'c.id', '=', 'o.curriculum_course_id')
                ->join('courses as k', 'k.id', '=', 'c.course_id')->join('departments as d', 'd.id', '=', 'k.department_id')
                ->where('o.status', 'published')->where('o.external_offering_id', 'like', 'PROTO-%')
                ->orderBy('o.external_offering_id')->get(['o.id', 'd.faculty_id'])->all();
            $rates = [
                DB::table('faculties')->where('code', 'DEMO-SCI')->value('id') => 0.63,
                DB::table('faculties')->where('code', 'PROTO-ART')->value('id') => 0.61,
                DB::table('faculties')->where('code', 'PROTO-BUS')->value('id') => 0.58,
                DB::table('faculties')->where('code', 'PROTO-HSC')->value('id') => 0.54,
            ];
            $rows = [$this->demoCompletion()];

            foreach ($offerings as $index => $offering) {
                $enrolments = DB::table('enrolments')->where('offering_id', $offering->id)
                    ->where('status', 'registered')->orderBy('id')->limit(400)->pluck('id')->all();
                $share = max(1, (int) floor(count($enrolments) * ($rates[$offering->faculty_id] ?? 0.6)));
                $modules = DB::table('modules')->where('offering_id', $offering->id)->orderBy('position')
                    ->limit($index < 34 ? 3 : 2)->pluck('id');
                $at = $this->moment($index, 84);
                foreach ($modules as $module) {
                    foreach (array_slice($enrolments, 0, $share) as $enrolment) {
                        $rows[] = [
                            'id' => (string) Str::uuid7(), 'enrolment_id' => $enrolment, 'module_id' => $module,
                            'last_seen' => $at, 'completed_at' => $at, 'created_at' => $at, 'updated_at' => $at,
                        ];
                    }
                }
            }

            foreach (array_chunk($rows, 400) as $chunk) {
                DB::table('lesson_progress')->insert($chunk);
            }
        });
    }

    /** @return array<string, mixed> */
    private function demoCompletion(): array
    {
        $module = DB::table('modules as m')->join('offerings as o', 'o.id', '=', 'm.offering_id')
            ->where('o.external_offering_id', 'DEMO-CSC101-2026-1')->value('m.id');
        $enrolment = DB::table('enrolments as e')->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->where('o.external_offering_id', 'DEMO-CSC101-2026-1')->where('e.status', 'registered')->value('e.id');
        $at = '2026-09-20 09:00:00';

        return [
            'id' => (string) Str::uuid7(), 'enrolment_id' => $enrolment, 'module_id' => $module,
            'last_seen' => $at, 'completed_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ];
    }

    private function moment(int $index, int $days): Carbon
    {
        return Carbon::parse('2026-09-05 09:00:00')->addDays(intdiv($index * $days, 77));
    }
}
