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
     * Every control is off and the breach threshold is zero — count what happens, end nothing on its own —
     * so a policy written years ago still means exactly what it meant the day it was saved.
     *
     * @return array{observe_visibility: bool, require_fullscreen: bool, block_tab_switching: bool, prevent_copy: bool, prevent_print: bool, block_devtools: bool, record_snapshots: bool, max_violations: int, auto_submit_on_breach: bool}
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
     * @return array{observe_visibility: bool, require_fullscreen: bool, block_tab_switching: bool, prevent_copy: bool, prevent_print: bool, block_devtools: bool, record_snapshots: bool, max_violations: int, auto_submit_on_breach: bool}
     */
    public static function readLockdown(array $stored): array
    {
        $switches = ['observe_visibility', 'require_fullscreen', 'block_tab_switching', 'prevent_copy', 'prevent_print', 'block_devtools', 'record_snapshots', 'auto_submit_on_breach'];
        $policy = [];

        foreach ($switches as $switch) {
            $policy[$switch] = filter_var($stored[$switch] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
        }

        $policy['max_violations'] = max(0, min(self::MAX_VIOLATIONS, (int) ($stored['max_violations'] ?? 0)));

        ksort($policy);

        return $policy;
    }

    /** The largest breach threshold the hall will hold: past this the setting is a typo, not a rule. */
    public const MAX_VIOLATIONS = 50;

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
