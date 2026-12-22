<?php

namespace Tests\Unit;

use App\Services\Portal\PortalHydrationValues;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * How a stored column reads against the text the feed publishes, how a preview names an unwritten record, and
 * which values a typed column may be handed.
 *
 * Each engine hands back a value its own way: a real boolean column answers with a PHP bool where SQLite
 * answers with the 0 and 1 it stores, and a decimal answers with the places that server keeps. A plain cast
 * turns false into an empty string, which the comparison reads as no value at all, so a stored flag would
 * disagree with the 0 written beside it on every load — rewriting rows the portal never moved and filing a
 * correction for each. These cases pin the comparison, because the suite runs on the tolerant engine.
 */
final class PortalHydrationValuesTest extends TestCase
{
    #[Test]
    public function a_stored_flag_agrees_with_the_value_the_feed_writes(): void
    {
        $this->assertTrue(PortalHydrationValues::same(false, PortalHydrationValues::flag(false)));
        $this->assertTrue(PortalHydrationValues::same(true, PortalHydrationValues::flag(true)));
        $this->assertSame('0', PortalHydrationValues::text(false));
        $this->assertSame('1', PortalHydrationValues::text(true));
    }

    #[Test]
    public function a_column_nobody_wrote_still_reads_as_a_change(): void
    {
        $this->assertFalse(PortalHydrationValues::same(null, PortalHydrationValues::flag(false)));
        $this->assertFalse(PortalHydrationValues::same(null, 'x'));
        $this->assertTrue(PortalHydrationValues::same(null, null));
        $this->assertTrue(PortalHydrationValues::same('   ', null));
    }

    #[Test]
    public function the_same_amount_written_at_another_scale_is_not_a_change(): void
    {
        $this->assertTrue(PortalHydrationValues::same('3.00000000', '3'));
        $this->assertTrue(PortalHydrationValues::same('3.5', '3.50'));
        $this->assertFalse(PortalHydrationValues::same('3.5', '3.6'));

        // A code that happens to be numeric keeps comparing as text, so a leading zero stays a real change.
        $this->assertFalse(PortalHydrationValues::same('0100', '100'));
    }

    #[Test]
    public function a_preview_placeholder_is_recognised_as_no_record_at_all(): void
    {
        $this->assertTrue(PortalHydrationValues::pending(PortalHydrationValues::PENDING.'courses:CS101'));
        $this->assertFalse(PortalHydrationValues::pending('2f6c1a88-0d2f-7b31-9c4a-112233445566'));
        $this->assertFalse(PortalHydrationValues::pending(null));

        $this->assertTrue(PortalHydrationValues::provisional([
            'course_id' => PortalHydrationValues::PENDING.'courses:CS101',
            'revision' => 1,
        ]));
        $this->assertFalse(PortalHydrationValues::provisional([
            'course_id' => '2f6c1a88-0d2f-7b31-9c4a-112233445566',
            'revision' => 1,
        ]));
    }

    #[Test]
    public function a_slot_names_one_record_across_the_whole_run(): void
    {
        $this->assertSame('courses|CS101', PortalHydrationValues::slot('courses', ['code' => 'CS101']));
        $this->assertSame(
            PortalHydrationValues::slot('courses', ['code' => 'CS101']),
            PortalHydrationValues::slot('courses', ['code' => 'CS101']),
        );
        $this->assertNotSame(
            PortalHydrationValues::slot('courses', ['code' => 'CS101']),
            PortalHydrationValues::slot('courses', ['code' => 'CS102']),
        );
    }

    #[Test]
    public function a_moment_is_a_day_the_calendar_has(): void
    {
        // The suite runs on the engine that would keep prose in a date column, so the shape is weighed here: the
        // server engines reject the whole batch for one bad value, and a span held as text cannot be compared.
        foreach (['2026-09-01', '2026-09-01 07:30:00', '2026-09-01T07:30:00.512+01:00', '2028-02-29'] as $value) {
            $this->assertTrue(PortalHydrationValues::isMoment($value), $value.' is a day the portal publishes.');
        }

        foreach (['later', '', '2026-13-01', '2026-02-30', '01/09/2026', '2026-09'] as $value) {
            $this->assertFalse(PortalHydrationValues::isMoment($value), $value.' is not a day a register can hold.');
        }
    }

    #[Test]
    public function units_are_an_amount_the_column_keeps_exactly(): void
    {
        foreach (['0', '3', '3.00000000', '2.5', '12.75000000'] as $value) {
            $this->assertTrue(PortalHydrationValues::isUnits($value), $value.' is a weight the portal publishes.');
        }

        // A ninth decimal place is the one figure the register cannot return unchanged: the server engines round it
        // and the load reports a correction for a credit weight nobody moved.
        foreach (['three', '', '-3', '+3', '.5', '3.', '3,5', '3.123456789', '3 ', ' 3', '1e3'] as $value) {
            $this->assertFalse(PortalHydrationValues::isUnits($value), $value.' is not an amount of units.');
        }
    }
}
