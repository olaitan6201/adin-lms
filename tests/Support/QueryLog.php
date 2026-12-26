<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * The reads a request made, in the one spelling an assertion can name.
 *
 * MySQL wraps an identifier in backticks while SQLite and PostgreSQL reach for double quotes, so a bound written
 * against `from "users"` reports a missing read on one server engine and a present read on the other. Normalising
 * the captured text — rather than the claim made about it — keeps one bound holding on every engine the suite runs,
 * and leaves a bound that reads no table at all indistinguishable from a read that did.
 */
final class QueryLog
{
    /**
     * The query text of every read since the log was flushed.
     *
     * @return list<string>
     */
    public static function reads(): array
    {
        return array_map(self::plain(...), array_column(DB::getQueryLog(), 'query'));
    }

    /**
     * The logged reads with their bindings and timings, which is what a count bound has to compare against.
     *
     * The normalised text replaces the captured one rather than standing beside it: an array union keeps the value
     * already held for a key both sides carry, which would hand back the driver's own spelling untouched.
     *
     * @return list<array{query: string, bindings: list<mixed>, time: float}>
     */
    public static function lines(): array
    {
        return array_map(
            fn (array $line): array => array_merge($line, ['query' => self::plain($line['query'])]),
            DB::getQueryLog(),
        );
    }

    /**
     * One captured statement, with the driver's own spelling of a column name replaced by the form assertions name.
     *
     * Values arrive as bindings rather than as text inside the statement, so the only backticks a logged query can
     * carry are the ones a MySQL identifier was wrapped in. PostgreSQL adds a second idiom: a column that is not
     * text is cast before it is compared, so a `like` over a kind or an object key reads as `"col"::text like`.
     * Both belong to the grammar rather than to the read, and a bound that named the predicate it is checking for
     * would otherwise be answered by which engine the suite happened to run on. Only a cast to text is taken back
     * out: one that changes the arithmetic a comparison is weighed in is part of what an assertion should see.
     */
    public static function plain(string $query): string
    {
        $quoted = str_replace('`', '"', $query);

        return preg_replace('/::(character varying|varchar|text)\b(\(\d+\))?/i', '', $quoted) ?? $quoted;
    }
}
