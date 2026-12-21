<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalReader;
use App\Services\Portal\PortalSnapshot;
use Generator;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GatePortal;
use Tests\TestCase;

/**
 * What the walk reads while a publisher writes beside it, on the engine the feed runs against.
 *
 * The seals a walk returns only mean something if the pages between them answered from one snapshot, and that
 * question needs the cluster {@see GatePortal} stands up rather than a file.
 */
#[Group('portal-engine')]
final class PortalSnapshotReadTest extends TestCase
{
    use GatePortal;

    /** One more faculty than a page carries, so the walk has a second page to resume into. */
    private const PAST_PAGE = PortalReader::BATCH + 1;

    protected function tearDown(): void
    {
        $this->dropPortalFeed();

        parent::tearDown();
    }

    #[Test]
    public function a_row_committed_while_the_walk_reads_is_neither_read_nor_hidden_from_the_seal(): void
    {
        $this->openPortalFeed();
        $this->publishFaculties(self::PAST_PAGE);

        $read = [];
        [$opened, $closed] = $this->walk($read, function (): void {
            $this->publishFaculty($this->facultyCode(999), 'A faculty added mid walk', 999);
        });

        $this->assertCount(self::PAST_PAGE, $read);
        $this->assertArrayNotHasKey($this->facultyCode(999), $read);
        $this->assertSame(self::PAST_PAGE, $opened->published);
        $this->assertSame(self::PAST_PAGE + 1, $closed->published);
    }

    #[Test]
    public function a_row_rewritten_before_the_walk_reaches_it_is_read_as_the_snapshot_held_it(): void
    {
        $this->openPortalFeed();
        $this->publishFaculties(self::PAST_PAGE);

        // The faculty on the far side of the first page, rewritten before the walk can resume onto it.
        $pending = $this->facultyCode(self::PAST_PAGE);

        $read = [];
        [$opened, $closed] = $this->walk($read, function () use ($pending): void {
            $this->rewriteFaculty($pending, 'Renamed while the walk read', 999);
        });

        // The row still arrives at the name the snapshot held it, and only the seal taken outside the read
        // transaction says the publisher moved. A walk that read the new value would have resumed past a record
        // whose place in the order the publisher had already changed.
        $this->assertSame(self::PAST_PAGE, $opened->published);
        $this->assertSame('Faculty '.self::PAST_PAGE, $read[$pending]);
        $this->assertSame(999, $closed->revision);
    }

    #[Test]
    public function the_feed_account_reads_the_published_view_and_not_the_table_behind_it(): void
    {
        $this->openPortalFeed();
        $this->publishFaculties(1);

        $this->assertSame(1, $this->feedCount(self::VIEW));

        try {
            $this->feedCount(self::BASE);
            $this->fail('The feed account read the portal table the published view stands on.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('permission denied for table', $e->getMessage());
        }
    }

    /**
     * Read the view under one walk, writing $midWrite once the first page has been carried away.
     *
     * @param  array<string, string>  $read  every faculty code the walk reached, mapped to the name it read
     * @return array{0: PortalSnapshot, 1: PortalSnapshot}
     */
    private function walk(array &$read, callable $midWrite): array
    {
        $pages = 0;

        return app(PortalReader::class)->snapshot(self::VIEW, function (PortalSnapshot $opened, Generator $gen) use (&$read, &$pages, $midWrite): void {
            foreach ($gen as $page) {
                foreach ($page as $row) {
                    $read[$row->required('faculty_code')] = $row->required('name');
                }

                $pages++;
                if ($pages === 1) {
                    $midWrite();
                }
            }
        });
    }
}
