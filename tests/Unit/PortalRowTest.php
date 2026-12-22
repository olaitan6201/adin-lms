<?php

namespace Tests\Unit;

use App\Services\Portal\PortalRow;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a published cell reads as once it reaches a writer.
 *
 * The views select every column as text, so a flag arrives in whatever spelling the export chose and the reader
 * cannot ask the source for its type. A comparison that hears only one casing turns a person the portal never
 * rated for teaching into a lecturer candidate and a course nobody made compulsory into a requirement; an empty
 * cell, which is also what a driver's own false casts to, is no answer rather than an affirmative one.
 */
final class PortalRowTest extends TestCase
{
    #[Test]
    public function a_flag_reads_as_no_however_the_export_spells_it(): void
    {
        foreach (['0', 'false', 'FALSE', 'False', 'no', 'NO', ' no '] as $value) {
            $this->assertFalse($this->flag($value), $value.' is not an affirmative answer.');
        }

        $this->assertNull($this->flag(''), 'An empty cell is a column nobody answered, not a flag the portal raised.');
        $this->assertNull($this->flag(null), 'A column the portal left out is no answer either.');

        foreach (['1', 'true', 'TRUE', 'yes', 'Y'] as $value) {
            $this->assertTrue($this->flag($value), $value.' is an affirmative answer.');
        }
    }

    /** The compulsory flag of a requirement row the portal published as exactly this text. */
    private function flag(?string $value): ?bool
    {
        return (new PortalRow('programme_requirements', ['is_compulsory' => $value]))->boolean('is_compulsory');
    }
}
