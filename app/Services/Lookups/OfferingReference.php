<?php

namespace App\Services\Lookups;

use App\Models\Offering;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The single reading of the offering reference a desk carries on its request. Desks hand out either the
 * record identifier or the external offering code, so one parameter cannot quietly mean two things: both
 * spellings are matched exactly here, an empty reference selects no offering and a reference that names
 * nothing is a 404 rather than a different desk's behaviour. Nothing is matched loosely.
 */
final class OfferingReference
{
    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return ['offering' => ['nullable', 'string', 'max:191']];
    }

    /**
     * The offering named by the request, or null when the desk carries no reference yet.
     */
    public static function fromRequest(Request $request): ?Offering
    {
        $request->validate(self::rules());
        $reference = trim((string) $request->input('offering', ''));

        return $reference === '' ? null : self::find($reference);
    }

    /**
     * Resolve a reference one of the offering lookups supplied.
     */
    public static function find(string $reference): Offering
    {
        $reference = trim($reference);

        if (! Str::isUuid($reference)) {
            return self::byCode($reference)->firstOrFail();
        }

        return self::byIdentifier($reference)->first() ?? self::byCode($reference)->firstOrFail();
    }

    /**
     * Would a reference resolve to an offering? Lets a form report a bad pick as a field error.
     */
    public static function names(string $reference): bool
    {
        $reference = trim($reference);

        if ($reference === '') {
            return false;
        }

        if (! Str::isUuid($reference)) {
            return self::byCode($reference)->exists();
        }

        return self::byIdentifier($reference)->exists() || self::byCode($reference)->exists();
    }

    private static function byIdentifier(string $reference): Builder
    {
        return Offering::query()->whereKey($reference);
    }

    private static function byCode(string $reference): Builder
    {
        return Offering::query()->where('external_offering_id', $reference);
    }
}
