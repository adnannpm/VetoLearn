<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class JoinLearningClassRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'size:12', 'ascii', 'alpha_num']];
    }
}
