<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One question the sitting carries, at the position and for the marks the lecturer set.
 *
 * The slot is the blueprint's only shape: position in the paper, the question that answers it, the marks
 * that question is worth. Which revision answers the slot is decided when the attempt opens and is recorded
 * on the attempt, never here. The bank is not stored: it is the course's shelf the question came from and
 * is read through the question.
 */
class ExamSlot extends DomainModel
{
    protected $table = 'exam_slots';

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Examination::class, 'exam_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class, 'question_id');
    }
}
