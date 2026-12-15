<?php

namespace App\Models;

use App\Enums\Assessment\OriginalityState;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What the originality engine concluded about one submission version, and the fingerprint it will reuse
 * the next time the cohort is compared.
 *
 * One row per version: a re-check replaces the standing result instead of accumulating history, and
 * originality is evidence a marker reads rather than an outcome to be appealed, so nothing here is
 * versioned the way a score change is. The engine identifier and its stated limitation are kept so a
 * score written under an old configuration can still be attributed.
 */
class OriginalityReport extends DomainModel
{
    protected $table = 'originality_reports';

    protected function casts(): array
    {
        return [
            'state' => OriginalityState::class,
            'score' => 'integer',
            'findings' => 'array',
            'checked_at' => 'immutable_datetime',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(SubmissionVersion::class, 'submission_version_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class, 'assignment_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class, 'offering_id');
    }

    /** @return HasMany<OriginalityMatch> */
    public function matches(): HasMany
    {
        return $this->hasMany(OriginalityMatch::class, 'report_id')->orderByDesc('score');
    }

    /** @return array<string, mixed> the persisted engine fingerprint of this version */
    public function index(): array
    {
        return (array) ($this->findings['index'] ?? []);
    }
}
