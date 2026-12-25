<?php

namespace Tests\Feature\Insights;

/**
 * Reads the lecturer surfaces a card opens and hands back what they counted, so a claim is always between the
 * landing card and the page its link leads to rather than between two services.
 */
trait LecturerDeskReconciliation
{
    /**
     * The landing, its course register and the per-course desks, all compared to the same read of the rows.
     *
     * @return array<string, mixed> the scanned desk the caller pins its figures against
     */
    private function assertDeskMatches(): array
    {
        $scanned = $this->scannedDesk('eelect');
        $landing = $this->data('/lecturer/overview')['overview'];
        $desk = $this->data('/lecturer/courses')['courses'];

        $this->assertSame($scanned['description'], $landing['description'], 'The lead sentence does not match the rows.');
        $this->assertSame($scanned['semester'], $landing['semester']);
        $this->assertSame($scanned['tiles'], $this->tilesOf($landing['tiles']));
        $this->assertSame($scanned['courses'], $this->rowsOf($landing['courses']));
        $this->assertSame($scanned['markingIds'], array_column($landing['marking'], 'id'), 'The queue list is not the filings the rows hold.');
        $this->assertSame([(int) $scanned['tiles'][0]['value'], (int) $scanned['tiles'][0]['figure']], array_values($desk['counts']), 'The register counts other rows than its card did.');
        $this->assertSame($scanned['courses'], $this->rowsOf($desk['courses']), 'The landing and its register list different courses.');
        $this->assertSame($scanned['tiles'][1]['value'], (string) $this->awaitingOnDoors($scanned['ids']), 'The course desks do not hold the queue the card counted.');
        $this->assertSame((string) $scanned['tiles'][3]['value'], $this->releasedMeanOnDoors($scanned['ids']), 'The gradebooks do not hold the results the card averaged.');

        return $scanned;
    }

    /** @param list<string> $ids @return int the queue each course desk is holding */
    private function awaitingOnDoors(array $ids): int
    {
        return array_sum(array_map(
            fn (string $offering): int => (int) $this->data('/lecturer/courses/'.$offering.'/assignments')['awaiting'],
            $ids,
        ));
    }

    /** @param list<string> $ids @return string the mean of the results each course gradebook has published */
    private function releasedMeanOnDoors(array $ids): string
    {
        $totals = [];

        foreach ($ids as $offering) {
            foreach ($this->data('/lecturer/gradebook/'.$offering)['sheet']['rows'] as $row) {
                if ($row['stage'] !== 'published') {
                    continue;
                }

                $totals[] = (float) $row['total'];
            }
        }

        return $totals === [] ? 'no released result' : number_format(array_sum($totals) / count($totals), 2);
    }

    /** @return list<string> the sessions that offering's register lists */
    private function registerIds(string $offering): array
    {
        return array_column($this->data('/lecturer/attendance/'.$offering)['desk']['registers'], 'id');
    }

    /** @param list<array<string, mixed>> $tiles @return list<array<string, mixed>> the cards without their icons */
    private function tilesOf(array $tiles): array
    {
        return array_map(fn (array $tile): array => collect($tile)->except('icon')->all(), $tiles);
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, mixed>> the course rows without their links */
    private function rowsOf(array $rows): array
    {
        $links = array_fill_keys(['openHref', 'learningHref', 'assessmentHref', 'classroomHref', 'assignmentsHref'], true);

        return array_map(fn (array $row): array => array_diff_key($row, $links), $rows);
    }

    /** @return list<string> the names the gradebook of that offering still lists */
    private function gradebookNames(string $offering): array
    {
        return array_column($this->data('/lecturer/gradebook/'.$offering)['sheet']['rows'], 'student');
    }
}
