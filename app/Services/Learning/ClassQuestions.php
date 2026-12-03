<?php

namespace App\Services\Learning;

use App\Models\ClassQuestion;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Models\User;
use App\Policies\ClassQuestionPolicy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class ClassQuestions
{
    public function __construct(private ClassQuestionPolicy $policy) {}

    /** @return Collection<int, ClassQuestion> */
    public function latest(ClassSession $session): Collection
    {
        return ClassQuestion::with(['author:id,full_name', 'answeredBy:id,full_name'])
            ->where('class_id', $session->id)->orderByDesc('created_at')->orderByDesc('id')
            ->limit(100)->get()->reverse()->values();
    }

    public function save(
        User $actor,
        Offering $offering,
        ClassSession $session,
        string $text,
        ?ClassQuestion $question = null,
    ): ClassQuestion {
        return DB::transaction(function () use ($actor, $offering, $session, $text, $question): ClassQuestion {
            $current = ClassSession::lockForUpdate()->findOrFail($session->id);
            abort_unless($this->policy->write($actor, $offering, $current, $question !== null), 403);
            if ($question === null) {
                $saved = ClassQuestion::forceCreate([
                    'class_id' => $current->id,
                    'user_id' => $actor->id,
                    'body' => $text,
                ]);
            } else {
                $saved = ClassQuestion::where('class_id', $current->id)->lockForUpdate()->findOrFail($question->id);
                $saved->forceFill(['answer' => $text, 'answered_by' => $actor->id, 'answered_at' => now()])->save();
            }

            return $saved->load(['author:id,full_name', 'answeredBy:id,full_name']);
        }, 3);
    }
}
