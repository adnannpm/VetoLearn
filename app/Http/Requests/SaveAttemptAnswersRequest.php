<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveAttemptAnswersRequest extends FormRequest
{
    /** @return array<string,list<string>> */
    public function rules(): array
    {
        return ['answers' => ['present', 'array', 'list', 'max:100'], 'answers.*' => ['required', 'array:question_id,answer'],
            'answers.*.question_id' => ['required', 'integer', 'min:1', 'distinct'], 'answers.*.answer' => ['present', 'nullable', 'string', 'max:10000']];
    }
}
