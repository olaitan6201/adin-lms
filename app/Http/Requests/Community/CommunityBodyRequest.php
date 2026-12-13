<?php

namespace App\Http\Requests\Community;

use Illuminate\Foundation\Http\FormRequest;

class CommunityBodyRequest extends FormRequest
{
    public function body(): string
    {
        return $this->validated('body');
    }

    public function title(): ?string
    {
        return $this->validated('title');
    }

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:191'],
            'body' => ['required', 'string', 'max:10000'],
        ];
    }
}
