<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuestionData
{
    /** @return array<string, string> */
    public static function types(): array
    {
        return ['multiple_choice' => 'Pilihan ganda', 'true_false' => 'Benar/salah', 'short_answer' => 'Jawaban singkat', 'essay' => 'Esai'];
    }

    /** @return array<string, string> */
    public static function difficulties(): array
    {
        return ['easy' => 'Mudah', 'medium' => 'Sedang', 'hard' => 'Sulit'];
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function validate(array $input, string $statePath = ''): array
    {
        try {
            return self::validated($input);
        } catch (ValidationException $error) {
            if ($statePath === '') {
                throw $error;
            }
            $messages = [];
            foreach ($error->errors() as $field => $errors) {
                $messages[$statePath.'.'.$field] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function validated(array $input): array
    {
        foreach (['topic', 'prompt', 'answer_key', 'rubric', 'explanation'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = trim($input[$field]);
            }
        }
        $type = $input['type'] ?? null;
        if ($type === 'multiple_choice' && is_array($input['options'] ?? null)) {
            $input['options'] = array_map(fn (mixed $option): mixed => is_string($option) ? trim($option) : $option, array_values($input['options']));
        }
        $data = Validator::make($input, [
            'topic' => ['nullable', 'string', 'max:150'],
            'prompt' => ['required', 'string', 'max:5000'],
            'type' => ['required', Rule::in(array_keys(self::types()))],
            'difficulty' => ['required', Rule::in(array_keys(self::difficulties()))],
            'weight' => ['required', 'integer', 'between:1,100'],
            'options' => ['exclude_unless:type,multiple_choice', 'required', 'array', 'between:2,6'],
            'options.*' => ['exclude_unless:type,multiple_choice', 'required', 'string', 'max:255'],
            'answer_key' => ['exclude_if:type,essay', 'required', 'string', 'max:255'],
            'rubric' => ['exclude_unless:type,essay', 'required', 'string', 'max:5000'],
            'explanation' => ['nullable', 'string', 'max:5000'],
        ])->validate();
        if ($type === 'multiple_choice') {
            $normalized = array_map(mb_strtolower(...), $data['options']);
            if (count(array_unique($normalized)) !== count($normalized)) {
                throw ValidationException::withMessages(['options' => 'Pilihan jawaban harus berbeda.']);
            }
            if (! in_array($data['answer_key'], $data['options'], true)) {
                throw ValidationException::withMessages(['answer_key' => 'Kunci harus sama dengan salah satu pilihan.']);
            }
        }
        if ($type === 'true_false' && ! in_array($data['answer_key'], ['true', 'false'], true)) {
            throw ValidationException::withMessages(['answer_key' => 'Pilih Benar atau Salah.']);
        }

        return [...$data, 'options' => $data['options'] ?? null, 'answer_key' => $data['answer_key'] ?? null, 'rubric' => $data['rubric'] ?? null];
    }
}
