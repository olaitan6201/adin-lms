<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One question a sitting's paper takes from a scheduled question bank.
 *
 * The slot is the blueprint's only shape: position in the paper, the bank to draw from, the marks that
 * question is worth. Which revision answers the slot is decided when the attempt opens and is recorded
 * on the attempt, never here.
 */
class ExamSlot extends DomainModel
{
    protected $table = 'exam_slots';

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Examination::class, 'exam_id');
    }

    public function drawFromBank(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class, 'draw_from_bank_id');
    }
}
