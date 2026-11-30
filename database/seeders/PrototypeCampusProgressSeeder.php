<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Lesson completions for the prototype campus. Every published section has its
 * first 61% of registrations open the material, and 61% of the modules carry a
 * completion, so the dashboard's coverage and participation figures agree.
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
            $offerings = DB::table('offerings as o')
                ->where('o.status', 'published')
                ->orderBy('o.external_offering_id')
                ->get(['o.id', 'o.external_offering_id']);
            $rows = [];
            $sections = 0;

            foreach ($offerings as $index => $offering) {
                $modules = DB::table('modules')->where('offering_id', $offering->id)
                    ->orderBy('position')->pluck('id');
                $proto = str_starts_with($offering->external_offering_id, 'PROTO-');
                // Three of four sections' modules for the first third of the campus, two thereafter.
                $take = $modules->count() === 1 ? 1 : ($proto && $sections++ >= 33 ? 2 : 3);
                $registered = DB::table('enrolments')->where('offering_id', $offering->id)
                    ->where('status', 'registered')->orderBy('id')->pluck('id');
                $enrolments = $registered->take(max(1, (int) floor($registered->count() * 0.61)));
                $at = Carbon::parse('2026-09-05 09:00:00')->addDays(intdiv($index * 84, $offerings->count()));

                foreach ($modules->take($take) as $module) {
                    foreach ($enrolments as $enrolment) {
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
}
