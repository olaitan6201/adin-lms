<?php

namespace Tests\Feature\Insights;

/**
 * Reads the learner surfaces a card opens and hands back what they counted, so every claim is between the
 * landing card and the page its link leads to rather than between two services.
 */
trait StudentDeskReconciliation
{
    /**
     * The landing, its register, its assignment board and each course player, all compared to one scan of the rows.
     *
     * @return array{landing: array<string, mixed>, scanned: array<string, mixed>}
     */
    private function assertStudentDeskMatches(): array
    {
        $scanned = $this->scannedStudentDesk('ada');
        $landing = $this->data('/student/overview')['overview'];
        $register = $this->data('/student/courses')['courses'];

        $this->assertSame($scanned['description'], $landing['description'], 'The lead sentence does not match the rows.');
        $this->assertSame($scanned['subtitle'], $landing['coursesSubtitle']);
        $this->assertSame($scanned['tiles'], $this->tilesOf($landing['tiles']));
        $this->assertSame($scanned['rows'], $this->rowsOf($landing['courses'], ['href']));
        $this->assertSame($scanned['pending'], $this->rowsOf(array_slice($landing['pending'], 0, 6), ['href']));
        $this->assertSame($scanned['pendingCount'], $landing['pendingCount']);
        $this->assertSame($scanned['rows'], $this->rowsOf($register['courses'], ['href', 'lecturer', 'mode', 'nextLesson']));
        $this->assertStringContainsString($scanned['units'].' unit', $register['description'], 'The register counts other units than the card did.');
        $this->assertSame(array_sum(array_column($scanned['rows'], 'lessonsCompleted')), $this->number($landing, 1), 'The lessons card is not the register finished.');

        return ['landing' => $landing, 'scanned' => $scanned];
    }

    /**
     * The board lists every assignment of the learner's courses with its own state, so the claim is that each
     * task the card counted appears there unchanged, and that the rest of the board is work she has filed.
     *
     * @param  array<string, mixed>  $scanned
     */
    private function assertBoardMatches(array $scanned): int
    {
        $board = $this->data('/student/assignments')['assignments'];
        $owed = array_column($scanned['pending'], null, 'id');
        $listed = [];

        foreach ($board['rows'] as $row) {
            $listed[(string) $row['id']] = collect($row)->only(['id', 'title', 'code', 'due', 'state', 'tone'])->all();
        }

        $mine = array_intersect_key($listed, $owed);
        ksort($mine);
        ksort($owed);

        $this->assertSame($scanned['pendingCount'], (int) $board['outstanding'], 'The board holds other work than the card counted.');
        $this->assertSame($owed, $mine, 'The card counted a task the board does not show as owed.');

        foreach (array_diff_key($listed, $owed) as $id => $row) {
            $this->assertNotEmpty($this->seatFiled((string) $id, $scanned['seats']),
                'The board lists '.$row['state'].' for a task no submission of her seats answers.');
        }

        return (int) $board['outstanding'];
    }

    /**
     * Each course's own attendance meter, and the landing roll-up proven to be the sum of the marks rather than a
     * copy of any one course.
     *
     * @param  list<string>  $ids
     * @return array<string, int> the percentage each player prints
     */
    private function assertAttendanceMatches(string $login, array $scanned, array $ids): array
    {
        $meters = [];

        foreach ($ids as $offering) {
            $card = $this->attendanceCard($login, [$offering]);

            if ($card['rate'] === null) {
                continue;
            }

            $meter = $this->attendanceMeter($this->data('/student/courses/'.$offering), $offering);

            $this->assertSame((int) $card['rate'], $meter['value'], 'The player and the card disagree about this course.');
            $this->assertSame($card['changeLabel'], $meter['caption']);
            $meters[$offering] = (int) $card['rate'];
        }

        $sessions = $scanned['sessions'];
        $rollup = $sessions['total'] === 0 ? null : (int) round(100 * $sessions['present'] / $sessions['total']);

        $this->assertSame($rollup === null ? null : $rollup.'%', $scanned['tiles'][3]['value'],
            'The card is not the '.$sessions['present'].' of '.$sessions['total'].' marks the registers hold.');
        $this->assertNotContains((string) $rollup, array_map(fn (int $rate): string => (string) $rate, $meters),
            'The roll-up repeats one course, so it proves nothing.');

        return $meters;
    }

    /** @return array<string, mixed> the player's attendance meter */
    private function attendanceMeter(array $page, string $offering): array
    {
        $meters = $page['player']['meters'] ?? $page['meters'];
        $found = collect($meters)->firstWhere('label', 'Attendance');
        $this->assertIsArray($found, 'The player of '.$offering.' prints no attendance meter.');

        return $found;
    }

    /** @param list<array<string, mixed>> $tiles @return list<array<string, mixed>> */
    private function tilesOf(array $tiles): array
    {
        return array_map(fn (array $tile): array => collect($tile)->except('icon')->all(), $tiles);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $extra
     * @return list<array<string, mixed>>
     */
    private function rowsOf(array $rows, array $extra): array
    {
        $drop = array_fill_keys($extra, true);

        return array_map(fn (array $row): array => array_diff_key($row, $drop), $rows);
    }

    /** @return int the digit a card is holding, read from its value */
    private function number(array $landing, int $index): int
    {
        return (int) $this->tilesOf($landing['tiles'])[$index]['value'];
    }
}
