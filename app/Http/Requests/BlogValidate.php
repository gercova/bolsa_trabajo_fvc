<?php

namespace App\Http\Requests;

use App\Support\HtmlSanitizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class BlogValidate extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'content' => [
                'required',
                'string',
                'max:500000',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (HtmlSanitizer::isMeaningfullyEmpty(is_string($value) ? $value : null)) {
                        $fail('El contenido del blog es obligatorio.');
                    }
                },
            ],
            'details' => ['nullable', 'string', 'max:100000'],
            'is_published' => ['nullable', 'boolean'],
            'remove_image' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif,avif', 'max:10240'],
            'images' => ['nullable', 'array', 'max:20'],
            'images.*' => ['file', 'image', 'mimes:jpeg,jpg,png,webp,gif,avif', 'max:10240'],
            'main_image_index' => ['nullable', 'integer', 'min:0'],
            'main_image_id' => ['nullable', 'integer'],
            'delete_images' => ['nullable', 'array'],
            'delete_images.*' => ['integer'],
        ];
    }

    /**
     * Get custom error messages for validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'El título de la publicación es obligatorio.',
            'title.string' => 'El título debe ser un texto válido.',
            'title.max' => 'El título no debe superar los 255 caracteres.',
            'content.required' => 'El contenido del blog es obligatorio.',
            'content.max' => 'El contenido excede el límite máximo permitido.',
            'details.max' => 'Los detalles adicionales exceden el límite máximo permitido.',
            'image.image' => 'El archivo seleccionado debe ser una imagen válida.',
            'image.mimes' => 'La imagen debe tener un formato válido (jpeg, png, jpg, webp, gif, avif).',
            'image.max' => 'La imagen no debe pesar más de 10 MB.',
            'images.array' => 'Las imágenes deben enviarse como una galería válida.',
            'images.max' => 'No puedes subir más de 20 imágenes en una misma operación.',
            'images.*.image' => 'Cada archivo de la galería debe ser una imagen válida.',
            'images.*.mimes' => 'Las imágenes deben tener formato PNG, JPEG, JPG, WEBP, GIF o AVIF.',
            'images.*.max' => 'Ninguna imagen de la galería debe pesar más de 10 MB.',
        ];
    }

    /**
     * Prepare inputs before validation.
     */
    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('title') && is_string($this->input('title'))) {
            $merged['title'] = trim($this->input('title'));
        }

        if ($this->has('content') && is_string($this->input('content'))) {
            $sanitizedContent = HtmlSanitizer::sanitize($this->input('content'));
            $merged['content'] = HtmlSanitizer::isMeaningfullyEmpty($sanitizedContent) ? '' : $sanitizedContent;
        }

        if ($this->has('details')) {
            $rawDetails = $this->input('details');
            if (is_string($rawDetails)) {
                $sanitizedDetails = HtmlSanitizer::sanitize($rawDetails);
                $merged['details'] = HtmlSanitizer::isMeaningfullyEmpty($sanitizedDetails) ? null : $sanitizedDetails;
            }
        }

        if ($this->has('is_published')) {
            $merged['is_published'] = filter_var($this->input('is_published'), FILTER_VALIDATE_BOOLEAN);
        }

        if ($this->has('remove_image')) {
            $merged['remove_image'] = filter_var($this->input('remove_image'), FILTER_VALIDATE_BOOLEAN);
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }
}
