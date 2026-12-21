<?php

namespace App\Services\Portal;

/**
 * The published requirements, read by the opaque key an offering answers rather than by the key's spelling.
 *
 * `programme_requirements` identifies each row by `requirement_key`, which the portal mints and may rewrite at
 * any length: the extract's own keys happen to read programme, level and course, and nothing in the contract
 * promises that shape. A reader that split the string on a separator would link an offering to whatever halves
 * fell out, would discard the level it cannot hold in a join, and would fail silently the day the portal
 * publishes `REQ-04d9c1f2`. So the key is treated as a name and the row it names is the reference: its programme,
 * its level and its course are taken from the columns the export publishes beside the key.
 *
 * This reads the whole view, not the part one pass walked. Whether a key names a published requirement is a
 * question about the export, so a load capped with `--limit`, or a row the walk declined, must not turn a real
 * requirement into news the portal never sent. {@see PortalViewFeed::refer} then does the placing: a requirement
 * the load has not reached yet is unresolvable by reference, which is reported as the pass that owns it left it.
 *
 * The index is built once, on first use, and holds only the keys the view publishes completely. A row whose
 * programme, level or course is empty names no single requirement, so it is remembered as unusable with the
 * reason rather than resolved to a half tuple. A published view carries one row per record, which is why the
 * latest reading of a key simply replaces the earlier one here as it does in the registers.
 */
final class PortalRequirementIndex
{
    /** @var array<string, array{programme: string, level: string, course: string}> */
    private array $usable = [];

    /** @var array<string, string> */
    private array $incomplete = [];

    private bool $built = false;

    public function __construct(private readonly PortalReader $reader) {}

    /**
     * @return array{programme: string, level: string, course: string}|null
     */
    public function requirement(string $key): ?array
    {
        $this->build();

        return $this->usable[$key] ?? null;
    }

    /** Why a key answers no requirement, in the words a receipt carries. */
    public function reason(string $key): string
    {
        $this->build();

        return $this->incomplete[$key] ?? 'the published requirements carry no requirement named '.$key;
    }

    private function build(): void
    {
        if ($this->built) {
            return;
        }

        $this->built = true;
        foreach ($this->reader->rows('programme_requirements') as $row) {
            $this->notice($row);
        }
    }

    private function notice(PortalRow $row): void
    {
        $key = $row->optional('requirement_key') ?? '';
        if ($key === '') {
            return;
        }

        $tuple = [
            'programme' => $row->optional('programme_code') ?? '',
            'level' => $row->optional('level_code') ?? '',
            'course' => $row->optional('course_code') ?? '',
        ];

        if (in_array('', $tuple, true)) {
            $this->incomplete[$key] = 'the published requirements carry it without the programme, level and course it stands for';
            unset($this->usable[$key]);

            return;
        }

        $this->usable[$key] = $tuple;
    }
}
