<?php

namespace App\Http\Requests;

use App\Models\JobVacancySubmission;
use Illuminate\Foundation\Http\FormRequest;

class JobVacancySubmissionReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return JobVacancySubmission::userCanManage($this->user());
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'review_notes' => $this->filled('review_notes') ? trim((string) $this->input('review_notes')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'review_notes.max' => 'Las observaciones de revisión no deben superar los 2000 caracteres.',
        ];
    }
}
