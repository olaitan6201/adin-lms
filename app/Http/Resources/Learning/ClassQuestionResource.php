<?php

namespace App\Http\Resources\Learning;

use App\Models\ClassQuestion;
use App\Models\Offering;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ClassQuestionResource extends JsonResource
{
    public function __construct(ClassQuestion $resource, private Offering $offering, private bool $canAnswer)
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => $this->author?->full_name ?? 'Account unavailable',
            'createdAt' => $this->created_at->toIso8601String(),
            'answer' => $this->answer,
            'answeredBy' => $this->answeredBy?->full_name,
            'answerUrl' => $this->canAnswer ? route('learning.questions.update', [
                'offering' => $this->offering->id,
                'session' => $this->class_id,
                'question' => $this->id,
            ], absolute: false) : null,
        ];
    }
}
