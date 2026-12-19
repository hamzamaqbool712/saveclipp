<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AnalyzeVideoRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'url' => preg_replace('/\s+/', '', trim((string) $this->input('url'))) ?? '',
        ]);
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'url' => ['required', 'url', 'max:2048'],
        ];
    }
}
