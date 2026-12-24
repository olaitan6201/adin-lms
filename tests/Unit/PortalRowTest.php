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
     * The institutional students view derives its counter with `greatest()` over a datetime and a bare string, so the
     * server types the result as a decimal and the one whole second it means arrives as "95634476.000000". That is
     * the same instant, so it is taken: refusing it left the largest view in the feed permanently unsealable, which
     * was this reader's bug rather than the export's. A *non-zero* fraction is a different instant inside a second
     * the register already holds, and rounding that would make newer news look current — the row keeps the revision
     * it was stored under, so the change is lost until the publisher moves a whole second. It is named instead, and
     * the load stops with the batch that met it.
     */
    #[Test]
    public function a_counter_that_holds_a_whole_second_in_text_is_that_second(): void
    {
        $this->assertSame(95634476, $this->counter('95634476.000000'));
        $this->assertSame(4, $this->counter('4.0'));
        $this->assertSame(4, $this->counter('4.000000'));
    }

    #[Test]
    public function a_counter_that_is_not_a_whole_second_is_named_rather_than_rounded(): void
    {
        foreach (['4.5', '4.000001', '-4', 'soon', '1e3'] as $value) {
            try {
                $this->counter($value);
                $this->fail($value.' is not a counter this walk can order rows by.');
            } catch (DomainException $named) {
                $this->assertStringContainsString('publishes '.$value.' where a replay counter belongs', $named->getMessage());
            }
        }

        // A cell the publisher left empty is refused one level earlier, by the accessor every required column goes
        // through — which is still a refusal naming the row, and not the counter message the shapes above get.
        try {
            $this->counter('');
            $this->fail('A row that published no counter was walked as if it carried one.');
        } catch (DomainException $named) {
            $this->assertStringContainsString('has no source_revision', $named->getMessage());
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
