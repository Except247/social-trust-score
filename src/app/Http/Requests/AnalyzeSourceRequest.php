<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AnalyzeSourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'inputType' => ['required', 'string', Rule::in(['url'])],
            'url' => ['required', 'string', 'url'],
            'text' => ['nullable', 'string'],
            'sourceType' => ['nullable', 'string'],
            'language' => ['nullable', 'string'],
            'taskType' => ['nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'inputType.in' => 'На этом этапе поддерживается только анализ публикации по URL.',
            'url.required' => 'Укажите URL публикации Twitter/X.',
            'url.url' => 'Укажите корректный URL публикации Twitter/X.',
        ];
    }
}
