<?php

namespace Tests\Support;

use App\Services\Portal\PortalKeyset;
use Illuminate\Database\QueryException;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Tests\Feature\Portal\PortalSnapshotReadTest;

/**
 * A portal connection that answers as a server engine while it reads the published views from a file.
 *
 * The statement that pins a walk to one snapshot is engine wording, so a test has to see whether the reader sends
 * it and when. SQLite has no such sentence to run, and a stand-in that reported SQLite would only prove that
 * nothing was said. This connection reports the engine named for it, answers every read from an in-memory copy of
 * the published views, and records the statements it is sent — keeping only the engine wording back, which a file
 * has no answer to. What a real engine does with that statement is proven against one by
 * {@see PortalSnapshotReadTest}.
 */
final class PortalEngineStandIn extends SQLiteConnection
{
    public const CONNECTION = 'portal_engine';

    /** The published view database the boundary this stand-in is read through was told to approve. */
    public const DATABASE = 'portalro_test';

    /** Every statement the walk sent, in order, each read counted as one. */
    public array $trace = [];

    /** Text of a sentence this engine refuses to hear, which is how a test says the open itself broke. */
    public string $refuses = '';

    /** Text of a read this engine answers with an error, which is how a test says the server broke on the walk's own comparisons. */
    public string $refusesRead = '';

    /** What the engine says back when it refuses a read, which is how a test names the error the walk has to interpret. */
    public string $readRefusal = 'SQLSTATE[42000]: Syntax error or access violation: 1267 Illegal mix of collations';

    public function __construct(string $engine)
    {
        parent::__construct(new PDO('sqlite::memory:'), self::DATABASE, '', ['driver' => $engine]);
        $this->unprepared((string) file_get_contents(PortalFeed::fixture()));
    }

    /**
     * Point the feed's reader at a copy of the published views held on a connection reporting $engine.
     *
     * The account is named rather than borrowed so the boundary sees a feed of its own, and the connection is
     * resolved through a manager extension because the reader takes its handle by name like any caller would.
     */
    public static function readingAs(string $engine): self
    {
        config([
            'database.connections.'.self::CONNECTION => [
                'driver' => $engine,
                'database' => self::DATABASE,
                'username' => 'portal_ro',
                'password' => '',
                'prefix' => '',
            ],
            'portal.connection' => self::CONNECTION,
            'portal.view_database' => self::DATABASE,
        ]);

        $standIn = new self($engine);
        DB::extend(self::CONNECTION, fn (): self => $standIn);

        return $standIn;
    }

    /**
     * @param  string  $query
     * @param  array<mixed>  $bindings
     */
    public function statement($query, $bindings = []): bool
    {
        $this->trace[] = 'statement: '.$query;

        // Engine wording is spelled as each driver spells it, so a match on it is weighed without minding case.
        if ($this->refuses !== '' && stripos($query, $this->refuses) !== false) {
            throw new PDOException('SQLSTATE[42000]: this engine will not speak "'.$query.'"');
        }
        if (stripos($query, 'isolation level') !== false) {
            return true;
        }

        return parent::statement($query, $bindings);
    }

    /**
     * @param  string  $query
     * @param  array<mixed>  $bindings
     * @return list<object>
     */
    public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = []): array
    {
        $this->trace[] = 'read';

        if ($this->refusesRead !== '' && stripos($query, $this->refusesRead) !== false) {
            throw new QueryException(self::CONNECTION, $query, $bindings, new PDOException($this->readRefusal));
        }

        return parent::select($this->speakable($query), $bindings, $useReadPdo, $fetchUsing);
    }

    /**
     * The walk's server wording as a file can hear it.
     *
     * Reporting the MySQL family is how a test says "spell this as a server engine would", and the collation the
     * walk then names on each text column has no meaning to the SQLite file holding the views — the same concession
     * this stand-in already makes to an isolation-level sentence. What a real server does with the clause is proven
     * by `php artisan portal:hydrate` against the View DB rebuilt from the institutional export, which is where the
     * mixed collations actually were.
     */
    private function speakable(string $query): string
    {
        return str_replace(' collate '.PortalKeyset::PIN, '', $query);
    }

    /**
     * The count of a statement's appearances, which is how a test says one walk speaks it once.
     */
    public function spoken(string $needle): int
    {
        $hits = 0;
        foreach ($this->trace as $line) {
            if (str_contains($line, $needle)) {
                $hits++;
            }
        }

        return $hits;
    }
}
