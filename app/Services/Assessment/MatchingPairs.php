<?php

namespace App\Services\Assessment;

use Illuminate\Validation\ValidationException;

/**
 * One matching question's pairs.
 *
 * The stored form keeps an opaque id per side, so the paper can shuffle the right column without the
 * candidate learning which label answers which, and the marks against those ids. The payload form is the
 * {left, right} rows the editor sent, read back as labels so a revision round-trips.
 */
class MatchingPairs
{
    /**
     * @param  mixed  $rows  list<array{left: string, right: string}>
     * @return array{left: list<array{id: string, label: string}>, right: list<array{id: string, label: string}>, pairs: array<string, string>}
     */
    public function store(mixed $rows): array
    {
        $left = [];
        $right = [];
        $pairs = [];
        foreach (array_values((array) $rows) as $row) {
            $given = trim((string) (is_array($row) ? ($row['left'] ?? '') : ''));
            $answer = trim((string) (is_array($row) ? ($row['right'] ?? '') : ''));

            if ($given === '' || $answer === '') {
                throw ValidationException::withMessages(['matching' => 'Fill both sides of every matching pair.']);
            }

            if (in_array($given, array_column($left, 'label'), true) || in_array($answer, array_column($right, 'label'), true)) {
                throw ValidationException::withMessages(['matching' => 'Matching labels must be unique within each side.']);
            }

            $leftId = $this->opaqueId();
            $rightId = $this->opaqueId();
            $left[] = ['id' => $leftId, 'label' => $given];
            $right[] = ['id' => $rightId, 'label' => $answer];
            $pairs[$leftId] = $rightId;
        }

        if (count($pairs) < 2 || count($pairs) > 20) {
            throw ValidationException::withMessages(['matching' => 'Supply between 2 and 20 matching pairs.']);
        }

        shuffle($right);

        return compact('left', 'right', 'pairs');
    }

    /**
     * @param  array<string, mixed>|null  $matching
     * @return list<array{left: string, right: string}>
     */
    public function form(?array $matching): array
    {
        if ($matching === null) {
            return [];
        }

        $right = array_column($matching['right'] ?? [], 'label', 'id');
        $pairs = $matching['pairs'] ?? [];
        $rows = [];

        // `pairs` is keyed by opaque ids, and a jsonb column hands an object's keys back sorted rather than in
        // the order written, so the row order comes from `left` — the list form, which both engines preserve.
        foreach ($matching['left'] ?? [] as $item) {
            $answer = $pairs[(string) ($item['id'] ?? '')] ?? null;
            $rows[] = [
                'left' => (string) ($item['label'] ?? ''),
                'right' => (string) ($right[$answer] ?? ''),
            ];
        }

        return $rows;
    }

    private function opaqueId(): string
    {
        return bin2hex(random_bytes(12));
    }
}
