<?php

namespace App\Services\Portal;

use DomainException;

/**
 * One row of a portal view, read through the published contract.
 *
 * Every accessor checks the column against PortalViewContract before touching the row, so a writer
 * cannot invent a field the portal never published, and a value the portal left NULL stays distinguishable
 * from an empty string the portal actually sent. Decimal columns come back as strings: credit units and
 * money-shaped portal values must reach their target columns without a float round trip.
 */
final class PortalRow
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(
        public readonly string $view,
        private readonly array $attributes,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function from(string $view, array $attributes): self
    {
        $missing = array_diff(PortalViewContract::columns($view), array_keys($attributes));
        if ($missing !== []) {
            throw new DomainException("Portal view {$view} returned no value for ".implode(', ', $missing).'.');
        }

        return new self($view, $attributes);
    }

    /**
     * A published value the portal chose to leave empty, such as a pathway with no specialization.
     */
    public function optional(string $column): ?string
    {
        $value = $this->value($column);

        return $value === null ? null : trim((string) $value);
    }

    public function value(string $column): mixed
    {
        if (! in_array($column, PortalViewContract::columns($this->view), true)) {
            throw new DomainException("Portal view {$this->view} does not publish {$column}.");
        }

        return $this->attributes[$column];
    }

    /**
     * A field the hydration cannot proceed without. A NULL here means the portal changed shape or the
     * row is incomplete, and neither is a condition to write through.
     */
    public function required(string $column): string
    {
        $value = $this->optional($column);
        if ($value === null || $value === '') {
            throw new DomainException("Portal {$this->view} row has no {$column}.");
        }

        return $value;
    }

    public function integer(string $column): ?int
    {
        $value = $this->optional($column);

        return $value === null ? null : (int) $value;
    }

    public function decimal(string $column): ?string
    {
        return $this->optional($column);
    }

    /**
     * A published flag, read however the export spells its answer. The views carry these columns as text, and a
     * case-sensitive comparison hears `FALSE` and `NO` as yes: a person the portal never rated for teaching
     * reported as a lecturer candidate, and a course nobody made compulsory weighted as one. An empty cell — which
     * is also what a driver's own `false` casts to — is no answer rather than an affirmative one.
     */
    public function boolean(string $column): ?bool
    {
        $value = $this->optional($column);
        if ($value === null || $value === '') {
            return null;
        }

        return ! in_array(strtolower($value), ['0', 'false', 'no'], true);
    }

    /**
     * A date or datetime as the portal wrote it, which is the shape the target columns take.
     */
    public function moment(string $column): ?string
    {
        return $this->optional($column);
    }

    /**
     * The replay counter the whole feed is ordered and de-duplicated on.
     *
     * A counter that is not a number cannot be ordered, resumed past, or compared against the row the LMS
     * already accepted, so it is named rather than read as zero: coercion would place the row at the front of the
     * walk and let it overwrite every later revision the register holds.
     *
     * The counter is a timestamp read as whole seconds, so an engine that derived it from a mix of datetime and text
     * hands the same instant wearing a zero fraction, and that fraction is taken. A *non-zero* fraction is a newer
     * instant inside a second the register already holds: rounding it would make the change look current and leave
     * the row unrevised, so it is named too.
     */
    public function revision(): int
    {
        $value = $this->required(PortalViewContract::TAIL[0]);
        if (! preg_match('/^\d+(\.0+)?$/', $value)) {
            throw new DomainException("Portal {$this->view} row ".$this->label().' publishes '.$value.' where a replay counter belongs.');
        }

        return (int) $value;
    }

    public function seenAt(): ?string
    {
        return $this->moment(PortalViewContract::TAIL[1]);
    }

    /**
     * The row as a person would name it: the view it came from and every column that identifies it there.
     * Reported exceptions carry this rather than a row ordinal, which means nothing once the batches rotate,
     * and rather than one leading column, which names only one side of an association.
     */
    public function label(): string
    {
        return $this->view.' '.implode('/', $this->key());
    }

    /**
     * Every column that identifies this row in its view, in the order the contract publishes them. This is the
     * shape a receipt stores, and the only part of a row that survives the portal rewriting it.
     *
     * @return array<string, string>
     */
    public function key(): array
    {
        $key = [];
        foreach (PortalViewContract::keyColumns($this->view) as $column) {
            $key[$column] = $this->required($column);
        }

        return $key;
    }

    /**
     * The receipt's identifier for this row: the view and its complete key, fixed-length so a composite of
     * several portal codes still fits the index that keeps one line per record.
     */
    public function keyDigest(): string
    {
        return self::keyDigestOf($this->view, $this->key());
    }

    /**
     * The digest one portal record's key carries in the feed's receipts, spelled the same way from the outside
     * as {@see self::keyDigest()} spells it from a row — which is what lets a reader ask what a finished load
     * placed for a code without rebuilding the row that carried it.
     *
     * @param  array<string, string>  $key
     */
    public static function keyDigestOf(string $view, array $key): string
    {
        return hash('sha256', $view."\0".json_encode($key, JSON_THROW_ON_ERROR));
    }

    /**
     * A fingerprint of what the portal sent for this row, excluding the two columns the publisher appends to
     * every view. Those carry the version and the moment the publisher looked, not the record: a replay that
     * re-stamps an unchanged row has to read as unchanged, or the feed has no way to tell a no-op from news.
     */
    public function digest(): string
    {
        $payload = [];
        foreach (PortalViewContract::columns($this->view) as $column) {
            if (in_array($column, PortalViewContract::TAIL, true)) {
                continue;
            }

            $value = $this->value($column);
            $payload[] = $column.'='.($value === null ? "\0" : (string) $value);
        }

        return hash('sha256', implode("\n", $payload));
    }
}
