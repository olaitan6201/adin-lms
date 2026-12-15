<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A scheduled sitting, its paper and the conditions its candidates are sat under.
 *
 * `security_policy` is an open jsonb column, so rows written before the hall grew its controls carry only
 * the two switches that existed then. {@see self::lockdown()} is the single place that reads it: every
 * consumer gets the same closed shape with the same defaults, and a stored row is never edited to make one
 * surface work.
 */
class Examination extends DomainModel
{
    protected $table = 'examinations';

    protected function casts(): array
    {
        return [
            'opens_at' => 'immutable_datetime',
            'closes_at' => 'immutable_datetime',
            'shuffle_options' => 'boolean',
            'shuffle_questions' => 'boolean',
            'security_policy' => 'array',
        ];
    }

    /**
     * The examination-hall conditions a sitting runs under, in the shape the hall enforces.
     *
     * Every control is off, no Safe Exam Browser key is listed and the breach threshold is zero — count what
     * happens, end nothing on its own — so a policy written years ago still means exactly what it meant the
     * day it was saved.
     *
     * @return array{auto_submit_on_breach: bool, block_devtools: bool, block_tab_switching: bool, max_violations: int, observe_visibility: bool, prevent_copy: bool, prevent_print: bool, record_snapshots: bool, require_fullscreen: bool, require_seb: bool, seb_keys: list<string>}
     */
    public function lockdown(): array
    {
        return self::readLockdown($this->security_policy ?? []);
    }

    /**
     * Normalise any stored policy — old two-switch rows, partial rows, rows written by another desk — to
     * the closed lockdown shape.
     *
     * @param  array<string, mixed>  $stored
     * @return array{auto_submit_on_breach: bool, block_devtools: bool, block_tab_switching: bool, max_violations: int, observe_visibility: bool, prevent_copy: bool, prevent_print: bool, record_snapshots: bool, require_fullscreen: bool, require_seb: bool, seb_keys: list<string>}
     */
    public static function readLockdown(array $stored): array
    {
        $switches = ['observe_visibility', 'require_fullscreen', 'block_tab_switching', 'prevent_copy', 'prevent_print', 'block_devtools', 'record_snapshots', 'auto_submit_on_breach', 'require_seb'];
        $policy = [];

        foreach ($switches as $switch) {
            $policy[$switch] = filter_var($stored[$switch] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
        }

        $policy['max_violations'] = max(0, min(self::MAX_VIOLATIONS, (int) ($stored['max_violations'] ?? 0)));
        $policy['seb_keys'] = self::readSebKeys($stored['seb_keys'] ?? []);

        ksort($policy);

        return $policy;
    }

    /**
     * The Browser Exam Keys this sitting will accept, as the canonical policy holds them.
     *
     * A key is the Base16 (hexadecimal) SHA256 string the SEB client displays in its Exam pane, which the
     * specification describes as "a SHA256 hash value (32 Bytes, 64 chars string when encoded Base16)":
     * https://safeexambrowser.org/developer/documents/SEB-Specification-BrowserExamKey.pdf
     *
     * Anything the paste did not deliver as such a key is dropped rather than stored, because a key that
     * cannot match a client is a door that never opens. The list is trimmed, deduplicated, sorted and
     * capped, so the same set of keys pasted in any order is the same policy and the same fingerprint.
     *
     * @param  mixed  $stored  a list of key strings, or the newline-separated text a desk pasted.
     * @return list<string>
     */
    private static function readSebKeys(mixed $stored): array
    {
        $lines = is_array($stored) ? $stored : preg_split('/\R/', (string) $stored);
        $keys = [];

        foreach ((array) $lines as $line) {
            if (! is_string($line)) {
                continue;
            }

            $key = trim($line);

            if ($key !== '' && preg_match(self::BROWSER_EXAM_KEY, $key) === 1) {
                $keys[$key] = $key;
            }
        }

        $keys = array_values($keys);
        sort($keys);

        return array_slice($keys, 0, self::MAX_SEB_KEYS);
    }

    /** The largest breach threshold the hall will hold: past this the setting is a typo, not a rule. */
    public const MAX_VIOLATIONS = 50;

    /** How many Browser Exam Keys one sitting may list: every SEB build and platform in the hall, plus room. */
    public const MAX_SEB_KEYS = 12;

    /**
     * The Browser Exam Key encoding the SEB client prints, per the Browser Exam Key specification: 64
     * Base16 characters. Case is preserved exactly as pasted, because the client hashes the key bytes it
     * holds and a re-cased copy of a key is a different key.
     *
     * @see https://safeexambrowser.org/developer/documents/SEB-Specification-BrowserExamKey.pdf
     */
    public const BROWSER_EXAM_KEY = '/^[0-9a-fA-F]{64}$/';

    public function item(): BelongsTo
    {
        return $this->belongsTo(AssessmentItem::class, 'item_id');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(ExamSlot::class, 'exam_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExaminationAttempt::class, 'exam_id');
    }

    public function accommodations(): HasMany
    {
        return $this->hasMany(Accommodation::class, 'exam_id');
    }
}
