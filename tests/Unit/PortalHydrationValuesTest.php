<?php

namespace Tests\Unit;

use App\Services\Portal\PortalHydrationValues;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * How a run names a record it carried forward without writing, which is what a preview is made of.
 *
 * A preview hands a child record the placeholder of a parent that never reached a register. No lookup can find
 * a row beneath such a value, and a uuid column refuses it as a parameter instead of answering with nothing,
 * so every writer has to read the placeholder as absence before it queries.
 */
final class PortalHydrationValuesTest extends TestCase
{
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
}
