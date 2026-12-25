<?php

namespace Tests\Feature\Insights;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The teaching log of one account: the registers it saved, the lesson files it put up and the marks it recorded,
 * grouped by the class each row belongs to. Attribution follows the account that saved the row, never the
 * authority grants it happens to hold, so a log that lists another lecturer's work disagrees here.
 */
trait DepartmentalActivityQueries
{
    /**
     * @return list<array{offering: string, registers: int, uploads: int, marks: int}> what one account saved
     *                                                                                 itself between two dates, per offering, which is the teaching log the desk reads
     */
    private function teachingActivity(string $actor, string $from, string $until, ?string $offering = null): array
    {
        $closes = Carbon::parse($until)->addDay()->toDateTimeString();
        $registers = $this->registerLog($actor, $from, $closes, $offering);
        $uploads = $this->uploadLog($actor, $from, $closes, $offering);
        $marks = $this->markLog($actor, $from, $closes, $offering);
        $taught = $registers->keys()->merge($uploads->keys())->merge($marks->keys())->unique()->sort()->values();

        return $taught->map(fn ($external): array => [
            'offering' => (string) $external,
            'registers' => (int) $registers->get($external, 0),
            'uploads' => (int) $uploads->get($external, 0),
            'marks' => (int) $marks->get($external, 0),
        ])->all();
    }

    /** @return Collection<string, int> classes this account saved a register for, per offering */
    private function registerLog(string $actor, string $from, string $closes, ?string $offering): Collection
    {
        return DB::table('attendance as a')
            ->join('classes as c', 'c.id', '=', 'a.class_id')
            ->join('offerings as o', 'o.id', '=', 'c.offering_id')
            ->where('a.recorded_by', $actor)
            ->where('a.recorded_at', '>=', $from)
            ->where('a.recorded_at', '<', $closes)
            ->when($offering !== null, fn ($query) => $query->where('o.id', $offering))
            ->groupBy('o.external_offering_id')
            ->selectRaw('o.external_offering_id as offering, COUNT(DISTINCT a.class_id) as total')
            ->get()->pluck('total', 'offering');
    }

    /** @return Collection<string, int> lessons this account put a file on, per offering */
    private function uploadLog(string $actor, string $from, string $closes, ?string $offering): Collection
    {
        return DB::table('material_versions as v')
            ->join('learning_materials as m', 'm.id', '=', 'v.material_id')
            ->join('modules as l', 'l.id', '=', 'm.module_id')
            ->join('offerings as o', 'o.id', '=', 'l.offering_id')
            ->where('v.created_by', $actor)->whereNotNull('v.file_id')
            ->where('v.created_at', '>=', $from)
            ->where('v.created_at', '<', $closes)
            ->when($offering !== null, fn ($query) => $query->where('o.id', $offering))
            ->groupBy('o.external_offering_id')
            ->selectRaw('o.external_offering_id as offering, COUNT(*) as total')
            ->get()->pluck('total', 'offering');
    }

    /** @return Collection<string, int> marks this account recorded, per offering */
    private function markLog(string $actor, string $from, string $closes, ?string $offering): Collection
    {
        return DB::table('assessment_scores as sc')
            ->join('assessment_items as i', 'i.id', '=', 'sc.item_id')
            ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')
            ->join('offerings as o', 'o.id', '=', 'b.offering_id')
            ->where('sc.changed_by', $actor)
            ->where('sc.changed_at', '>=', $from)
            ->where('sc.changed_at', '<', $closes)
            ->when($offering !== null, fn ($query) => $query->where('o.id', $offering))
            ->groupBy('o.external_offering_id')
            ->selectRaw('o.external_offering_id as offering, COUNT(*) as total')
            ->get()->pluck('total', 'offering');
    }
}
