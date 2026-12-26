<?php

namespace Tests\Unit;

use App\Services\Assessment\DeskPoints;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The recorded marking trail as a server database hands it back, rather than as the marker wrote it.
 *
 * An award is kept in the audit beside the revision and reason that carried it, and it is shown in the same column
 * as the marks above it. Writing an award onto a decimal column keeps that column's padding, so the same `5` comes
 * back as `5.00000000` on one server and `5` on another: the read decides which the desk prints. SQLite never
 * pads, so only the shape pinned here keeps the read honest on the engines an installation runs on.
 */
final class DeskPointsTrailTest extends TestCase
{
    #[Test]
    public function a_recorded_award_is_shown_without_the_padding_its_column_kept(): void
    {
        $trail = DeskPoints::showTrail(['awards' => [
            ['question' => 'q1', 'maximum' => '5.00000000', 'previous' => null, 'points' => '5.00000000'],
            ['question' => 'q2', 'maximum' => '5.00000000', 'previous' => '2.00000000', 'points' => '2'],
        ]]);

        $this->assertSame(['5', '2'], array_column($trail['awards'], 'points'));
        $this->assertSame(['5', '5'], array_column($trail['awards'], 'maximum'));
        $this->assertSame('2', $trail['awards'][1]['previous']);
        $this->assertNull($trail['awards'][0]['previous'], 'A first award had no figure before it, and shows none.');
    }

    #[Test]
    public function a_zero_award_stands_as_zero_rather_than_an_empty_cell(): void
    {
        $trail = DeskPoints::showTrail(['awards' => [
            ['question' => 'q1', 'maximum' => '5.00000000', 'points' => '0.00000000'],
        ]]);

        $this->assertSame('0', $trail['awards'][0]['points'], 'Every fractional digit was zero, not the award.');
    }

    #[Test]
    public function the_record_around_the_awards_is_handed_on_and_the_awards_take_their_place(): void
    {
        $trail = DeskPoints::showTrail([
            'revision' => 3,
            'reason' => 'Marked against the guides',
            'awards' => [['question' => 'q1', 'points' => '5.00000000', 'objective' => true]],
        ]);

        $this->assertSame(3, $trail['revision']);
        $this->assertSame('Marked against the guides', $trail['reason']);
        $this->assertTrue($trail['awards'][0]['objective'], 'The read shows the figures and keeps what the row records.');
        $this->assertCount(1, $trail['awards'], 'The shown rows stand in the record, not beside the stored ones.');
    }

    #[Test]
    public function a_record_that_filed_no_awards_is_handed_on_as_it_stands(): void
    {
        $this->assertSame(['reason' => 'Score corrected'], DeskPoints::showTrail(['reason' => 'Score corrected']));
    }
}
