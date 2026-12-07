<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Question extends DomainModel
{
    protected $table = 'questions';

    public function bank(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class, 'bank_id');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(QuestionVersion::class, 'question_id')->orderByDesc('revision');
    }
}
