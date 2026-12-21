<?php

namespace App\Services\Portal;

/**
 * The programme and the two shapes the LMS keeps for it.
 *
 * The portal publishes a programme once. Here it is a legacy `programmes` row, which the roster importer
 * resolves a department through, and an `academic_programmes` row, which the curriculum and pathway desks
 * read; the compatibility CHECK between them accepts either parent, so neither table may be left empty and
 * both are keyed on the same code. Levels arrive twice for the same reason: `academic_levels` is the bare
 * number every other register points at, and `programme_levels` is that number read as one of a programme's
 * own, which is where a curriculum later points.
 *
 * The pathway view publishes no specialization code while `academic_pathways.specialization_id` is NOT NULL,
 * so each pathway is given its owning department's general track under the code the demo registers already
 * use. Keyed by department, that record is a neighbour of the demo one rather than a collision.
 *
 * The owning department is institutional master data, which the portal holds and a desk does not decide, so a
 * feed that names a new home for a programme moves it. Only the department moves: the code the registers key
 * the programme by, and every record hanging off it, are untouched by the correction.
 */
final class PortalProgrammeWriter
{
    private const string TRACK_CODE = 'GEN';

    private const string TRACK_NAME = 'General track';

    /**
     * @return array<string, string> the portal's pathway codes mapped to the records placed for them, which is
     *                               how the curriculum pass resolves the pathway a requirement names: an `academic_pathways` row holds
     *                               no code of its own, so the portal's name for it lives only with the pass that placed it.
     */
    public function write(PortalHydrationRun $run, PortalViewFeed $feed): array
    {
        $owners = $this->programmes($run, $feed);
        $this->levels($run, $feed);
        $pathways = $this->pathways($run, $feed, $owners);

        $tables = [
            'programmes',
            'academic_programmes',
            'academic_levels',
            'programme_levels',
            'specializations',
            'academic_pathways',
        ];
        foreach ($tables as $table) {
            $run->record($table);
        }

        return $pathways;
    }

    /**
     * @return array<string, string> every programme placed, mapped to its owning department code
     */
    private function programmes(PortalHydrationRun $run, PortalViewFeed $feed): array
    {
        $owners = [];
        $feed->walk($run, 'programmes', function (PortalHydrationRun $run, PortalRow $row) use ($feed, &$owners): void {
            $key = ['code' => $row->required('programme_code')];
            $owning = $row->required('owning_department_code');
            $department = $feed->refer($run, $row, 'departments', ['code' => $owning]);
            if ($department === null) {
                return;
            }

            $name = $row->required('title');
            $run->place($row->view, 'programmes', $key, ['department_id' => $department, 'name' => $name]);
            $run->place($row->view, 'academic_programmes', $key, ['name' => $name]);
            $owners[$row->required('programme_code')] = $owning;
        });

        return $owners;
    }

    private function levels(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $feed->walk($run, 'programme_levels', function (PortalHydrationRun $run, PortalRow $row) use ($feed): void {
            $number = $row->required('level_code');
            $run->place($row->view, 'academic_levels', ['label' => $number]);
            $programme = $feed->refer($run, $row, 'academic_programmes', ['code' => $row->required('programme_code')]);
            if ($programme === null) {
                return;
            }

            $key = ['academic_programme_id' => $programme, 'code' => $number];
            $position = $run->whole($row, 'position');
            if ($position === null) {
                return;
            }

            $attributes = ['label' => $row->required('label'), 'position' => $position];
            $run->place($row->view, 'programme_levels', $key, $attributes);
        });
    }

    /**
     * @param  array<string, string>  $owners
     * @return array<string, string> the portal's pathway codes mapped to the records placed for them
     */
    private function pathways(PortalHydrationRun $run, PortalViewFeed $feed, array $owners): array
    {
        $placed = [];
        $feed->walk($run, 'programme_pathways', function (PortalHydrationRun $run, PortalRow $row) use ($feed, $owners, &$placed): void {
            $programme = $row->required('programme_code');
            $track = $this->track($run, $feed, $row, $owners[$programme] ?? null);
            $core = $feed->refer($run, $row, 'academic_programmes', ['code' => $programme]);
            if ($track === null || $core === null) {
                return;
            }

            $identity = ['specialization_id' => $track, 'academic_programme_id' => $core];
            $id = $run->place($row->view, 'academic_pathways', $identity);
            if ($id !== null) {
                $placed[$row->required('pathway_code')] = $id;
            }
        });

        return $placed;
    }

    private function track(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, ?string $department): ?string
    {
        if ($department === null) {
            $run->refuse($row->label().': no programme named '.$row->required('programme_code').', so no track can be given to it.');

            return null;
        }

        $owning = $feed->refer($run, $row, 'departments', ['code' => $department]);

        return $owning === null ? null : $run->place(
            $row->view,
            'specializations',
            ['department_id' => $owning, 'code' => self::TRACK_CODE],
            ['name' => self::TRACK_NAME],
        );
    }
}
