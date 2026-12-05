<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isNew = $this->route('project') === null;

        return [
            'business_name' => [$isNew ? 'required' : 'prohibited', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:100'],
            'google_business_url' => ['nullable', 'string', 'max:2000'],
            'links' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'files' => ['nullable', 'array', 'max:20'],
            'files.*' => ['file', 'max:15360', 'mimes:pdf,jpg,jpeg,png,webp,txt,csv,md'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'files.*.mimes' => 'Files must be PDF, JPG, PNG, WebP, TXT or CSV.',
            'files.*.max' => 'Each file must be 15 MB or smaller.',
        ];
    }
}
