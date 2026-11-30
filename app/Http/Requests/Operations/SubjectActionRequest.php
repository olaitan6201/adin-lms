<?php

namespace App\Http\Requests\Operations;

use App\Models\User;
use App\Services\Operations\PrivacyReferenceOptions;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Model;

/**
 * Revalidates the references an officer chose from the desk lookups against the route they are posted
 * to, so a stale or edited client cannot act on an account the subject search would not have offered.
 */
abstract class SubjectActionRequest extends CaseReferenceRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'subject' => ['nullable', 'uuid'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $after): void {
            foreach ($this->references() as $field => $noun) {
                $this->rejectDetachedReference($after, $field, $noun);
            }

            $this->rejectUnofferedSubject($after);
        });
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['subject.uuid' => 'Choose the affected account from the search results.'];
    }

    /**
     * Body fields that must agree with a route parameter, keyed by field with the noun used in the message.
     *
     * @return array<string, string>
     */
    protected function references(): array
    {
        return ['subject' => 'the affected account'];
    }

    /**
     * The key of a route parameter, whether the framework bound a model or handed back the raw segment.
     */
    protected function routeKey(string $parameter): string
    {
        $value = $this->route($parameter);

        return $value instanceof Model ? (string) $value->getKey() : (string) $value;
    }

    private function rejectDetachedReference(Validator $validator, string $field, string $noun): void
    {
        $submitted = $this->input($field);

        if (is_string($submitted) && $submitted !== $this->routeKey($field)) {
            $validator->errors()->add($field, 'Choose '.$noun.' this action targets.');
        }
    }

    private function rejectUnofferedSubject(Validator $validator): void
    {
        $actor = $this->user();

        if ($actor instanceof User && PrivacyReferenceOptions::offers($actor, $this->routeKey('subject')) === false) {
            $validator->errors()->add('subject', 'Choose the affected account from the search results.');
        }
    }
}
