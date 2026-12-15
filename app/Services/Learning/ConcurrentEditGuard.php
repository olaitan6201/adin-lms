<?php

namespace App\Services\Learning;

use App\Models\DomainModel;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Every lecturer allocated to an offering may edit its lessons and classes, so two of them can hold the
 * same record open at once. A write carries the revision the editor was shown; when the stored revision
 * has moved on, the write is refused rather than allowed to overwrite the co-teacher's saved work. The
 * refusal is a validation error on the token field so the form that sent it renders the notice inline,
 * and it names whoever made the competing edit because that person's text is now the live version.
 */
final class ConcurrentEditGuard
{
    /**
     * The revision a caller means to defend. An empty field from an unedited form and a caller that
     * never read the record both mean "no token", so neither can be mistaken for revision 0.
     */
    public static function token(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * @param  int|null  $expected  the revision the editor's form was rendered from, absent when the caller has none
     */
    public static function refuseStaleWrite(DomainModel $record, ?int $expected, string $noun): void
    {
        if (! $record->exists || $expected === null || $expected === (int) $record->revision) {
            return;
        }

        throw ValidationException::withMessages(['expected_revision' => self::notice($record, $noun)]);
    }

    /** A created record opens the count at 1; a matched write moves it on by one. */
    public static function nextRevision(DomainModel $record): int
    {
        return $record->exists ? (int) $record->revision + 1 : 1;
    }

    private static function notice(DomainModel $record, string $noun): string
    {
        $editor = $record->updated_by === null
            ? null
            : User::whereKey($record->updated_by)->value('full_name');

        if ($editor === null) {
            return "Someone else changed this {$noun} while you were editing. Reload to see the saved version before saving again.";
        }

        return "{$editor} changed this {$noun} while you were editing. Reload to see their version before saving.";
    }
}
