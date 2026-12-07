<?php

namespace App\Services\Student;

use App\Services\Assessment\DeskFiles;
use Illuminate\Support\Carbon;

/**
 * The two cards under the assignment register: this learner's own hand-ins, and the prose a lecturer
 * released with a mark. Both lists are cut from the material StudentAssignmentRows already read, so
 * neither card asks the database for a fact the register table holds.
 */
final class StudentAssignmentPanels
{
    /** The prose card keeps three sentences; a fourth pushes the closing note below the fold. */
    private const RETURNED_ROWS = 3;

    /**
     * This learner's own hand-ins, newest first, named by the files the version really carries. A version
     * with no file row is still a hand-in the register counts, so it keeps its time and receipt instead
     * of disappearing from the card.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, array{version: object|null, files: list<array{name: string, size: string, bytes: int}>, bytes: int}>  $uploads
     * @return list<array<string, mixed>>
     */
    public function submissions(array $rows, array $uploads): array
    {
        $register = array_column($rows, null, 'id');
        $entries = [];

        foreach ($uploads as $assignmentId => $upload) {
            $row = $register[$assignmentId] ?? null;
            $version = $upload['version'];

            if ($row === null || $version === null) {
                continue;
            }

            $entries[] = $this->submission($row, $version, $upload);
        }

        usort($entries, fn (array $earlier, array $later): int => $later['handedIn'] <=> $earlier['handedIn']);

        return array_map($this->strip(...), $entries);
    }

    /**
     * The marks returned to this learner that came with a sentence, capped at the card's own three.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, object|null>  $returned
     * @return list<array<string, mixed>>
     */
    public function feedback(array $rows, array $returned): array
    {
        $entries = [];

        foreach ($rows as $row) {
            $score = $returned[$row['id']] ?? null;
            $sentence = $this->text($score?->feedback);

            if ($sentence === null || $row['score'] === null) {
                continue;
            }

            $entries[] = [
                'id' => $row['id'],
                'title' => $row['title'],
                'code' => $row['code'],
                'feedback' => $sentence,
                'score' => $row['score'],
            ];
        }

        return array_slice($entries, 0, self::RETURNED_ROWS);
    }

    /**
     * One hand-in stated in its own words: several files are counted, never concatenated, and a version
     * carrying none is described by the time it arrived.
     *
     * @param  array<string, mixed>  $row
     * @param  array{version: object|null, files: list<array{name: string, size: string, bytes: int}>, bytes: int}  $upload
     * @return array<string, mixed>
     */
    private function submission(array $row, object $version, array $upload): array
    {
        $files = $upload['files'];
        $several = count($files) > 1;

        return [
            'id' => (string) $version->id,
            'title' => $row['title'],
            'filename' => $files === [] ? null : ($several ? count($files).' files' : $files[0]['name']),
            'size' => $files === [] ? null : ($several ? DeskFiles::size($upload['bytes']) : $files[0]['size']),
            'submitted' => $this->stamp($version->submitted_at),
            'receipt' => $this->text($version->receipt),
            'state' => $row['state'],
            'tone' => $row['tone'],
            'handedIn' => Carbon::parse((string) $version->submitted_at)->getTimestamp(),
        ];
    }

    /**
     * The sort key behind newest-first never reaches the page.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function strip(array $entry): array
    {
        return collect($entry)->except('handedIn')->all();
    }

    /** An instant read the way the register reads one: app timezone, no timezone suffix. */
    private function stamp(mixed $at): string
    {
        return Carbon::parse((string) $at)->timezone(config('app.timezone'))->format('j M, H:i');
    }

    /** A blank or absent column reads as nothing rather than an empty label. */
    private function text(mixed $value): ?string
    {
        return trim((string) $value) ?: null;
    }
}
