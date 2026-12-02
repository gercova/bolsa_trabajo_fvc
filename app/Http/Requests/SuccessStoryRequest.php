<?php

namespace App\Http\Requests;

use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SuccessStoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('content')) {
            $this->merge([
                'content' => HtmlSanitizer::sanitize((string) $this->input('content')),
            ]);
        }

        if ($this->has('details')) {
            $sanitizedDetails = HtmlSanitizer::sanitize((string) $this->input('details'));
            $this->merge([
                'details' => HtmlSanitizer::isMeaningfullyEmpty($sanitizedDetails) ? null : $sanitizedDetails,
            ]);
        }

        $this->merge([
            'study_program_id' => $this->filled('study_program_id') ? $this->input('study_program_id') : null,
            'main_image_id' => $this->filled('main_image_id') ? $this->input('main_image_id') : null,
            'main_image_index' => $this->filled('main_image_index') ? $this->input('main_image_index') : null,
            'is_featured' => $this->boolean('is_featured'),
            'is_published' => $this->has('is_published') ? $this->boolean('is_published') : true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'student_name' => ['required', 'string', 'max:255'],
            'study_program_id' => ['nullable', 'integer', 'exists:study_programs,id'],
            'graduation_year' => ['nullable', 'string', 'max:20'],
            'current_position' => ['nullable', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'quote' => ['nullable', 'string', 'max:1000'],
            'content' => ['required', 'string'],
            'details' => ['nullable', 'string'],
            'is_featured' => ['boolean'],
            'is_published' => ['boolean'],
            'images' => ['nullable', 'array', 'max:20'],
            'images.*' => ['image', 'mimes:jpeg,jpg,png,webp,gif,avif', 'max:10240'],
            'delete_images' => ['nullable', 'array'],
            'delete_images.*' => ['integer'],
            'main_image_id' => ['nullable', 'integer'],
            'main_image_index' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (HtmlSanitizer::isMeaningfullyEmpty($this->input('content'))) {
                $validator->errors()->add('content', 'La historia o relato del caso de éxito es obligatorio.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'El título del caso de éxito es obligatorio.',
            'student_name.required' => 'El nombre del estudiante o egresado es obligatorio.',
            'study_program_id.exists' => 'El programa de estudios seleccionado no es válido.',
            'content.required' => 'El relato del caso de éxito es obligatorio.',
            'images.max' => 'Puedes subir como máximo 20 imágenes por caso de éxito.',
            'images.*.image' => 'Cada archivo debe ser una imagen válida.',
            'images.*.mimes' => 'Las imágenes deben ser de tipo JPG, PNG, WEBP, GIF o AVIF.',
            'images.*.max' => 'Cada imagen no debe superar los 10 MB.',
        ];
    }
}
