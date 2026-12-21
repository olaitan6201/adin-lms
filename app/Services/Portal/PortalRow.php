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

    public function boolean(string $column): ?bool
    {
        $value = $this->optional($column);

        return $value === null ? null : ! in_array($value, ['0', 'false', 'no'], true);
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
     */
    public function revision(): int
    {
        return (int) $this->required(PortalViewContract::TAIL[0]);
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
        $parts = [];
        foreach (PortalViewContract::keyColumns($this->view) as $column) {
            $parts[] = $this->required($column);
        }

        return $this->view.' '.implode('/', $parts);
    }
}
