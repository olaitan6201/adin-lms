<?php

namespace App\Models;

use App\Enums\QuestionBankAccess;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionBank extends DomainModel
{
    protected $table = 'question_banks';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'access' => QuestionBankAccess::class,
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }
}
