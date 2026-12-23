<?php

namespace Tests\Unit;

use App\Services\Portal\PortalRow;
use DomainException;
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

    /**
     * The replay counter the whole walk is ordered and resumed on (handoff item P2).
     *
     * One published view types it as decimal(18,6), so a row arrives as "4.000000" and the same row can arrive as
     * "4.5" once the publisher's clock moves. Rounding either would order the record against a revision the portal
     * never sent, and a walk that resumed past a rounded counter could skip the records that tie inside it. Naming
     * the value is the answer: the load stops with the batch that met it, and the row is readable again the moment
     * the export publishes a whole number.
     */
    #[Test]
    public function a_counter_the_export_writes_with_a_fractional_part_is_named_rather_than_rounded(): void
    {
        foreach (['4.000000', '4.5', '-4', 'later'] as $value) {
            try {
                $this->counter($value);
                $this->fail($value.' is not a counter this walk can order rows by.');
            } catch (DomainException $named) {
                $this->assertStringContainsString('publishes '.$value.' where a replay counter belongs', $named->getMessage());
            }
        }
    }

    #[Test]
    public function a_counter_the_export_writes_as_a_whole_number_is_taken_however_the_driver_hands_it_over(): void
    {
        // Refusing only the shapes the walk cannot order by: an integral column arrives as text from an emulated
        // prepare and as an int from a native one, and both name the same revision.
        $this->assertSame(4, $this->counter('4'));
        $this->assertSame(4, $this->counter(4));
        $this->assertSame(0, $this->counter('0'), 'The first revision a publisher writes is a counter, not an absence.');
    }

    /** The replay counter of a faculties row that published exactly this value. */
    private function counter(mixed $value): int
    {
        return (new PortalRow('faculties', ['faculty_code' => 'FBA', 'source_revision' => $value]))->revision();
    }

    /** The compulsory flag of a requirement row the portal published as exactly this text. */
    private function flag(?string $value): ?bool
    {
        return (new PortalRow('programme_requirements', ['is_compulsory' => $value]))->boolean('is_compulsory');
    }
}
