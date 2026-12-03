<?php

namespace App\Http\Requests;

use App\Models\CertificateSignature;
use Illuminate\Foundation\Http\FormRequest;

class CertificateSignatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $courseIds = $this->input('course_ids');
        if (is_string($courseIds)) {
            $decoded = json_decode($courseIds, true);
            $courseIds = is_array($decoded) ? $decoded : array_filter(explode(',', $courseIds));
        }

        $this->merge([
            'applies_to_all_courses' => $this->boolean('applies_to_all_courses'),
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : true,
            'seal_position' => $this->input('seal_position') ?: 'left',
            'display_order' => $this->filled('display_order') ? (int) $this->input('display_order') : 1,
            'course_ids' => is_array($courseIds) ? array_values(array_unique(array_filter(array_map('intval', $courseIds)))) : [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var CertificateSignature|null $existing */
        $existing = $this->route('certificateSignature');
        $isUpdate = $existing instanceof CertificateSignature;

        $sealRule = $isUpdate && ! empty($existing->seal_path) ? 'nullable' : 'required';
        $sigRule = $isUpdate && ! empty($existing->signature_path) ? 'nullable' : 'required';

        return [
            'role_key' => ['nullable', 'string', 'max:60'],
            'signer_name' => ['required', 'string', 'max:180'],
            'position_title' => ['required', 'string', 'max:180'],
            'institution_label' => ['nullable', 'string', 'max:120'],
            'seal_position' => ['required', 'string', 'in:left,right'],
            'display_order' => ['required', 'integer', 'min:1', 'max:99'],
            'applies_to_all_courses' => ['boolean'],
            'is_active' => ['boolean'],
            'course_ids' => ['nullable', 'array'],
            'course_ids.*' => ['integer', 'exists:courses,id'],
            'seal_image' => [$sealRule, 'file', 'mimes:png,jpg,jpeg,webp,gif,svg', 'max:5120'],
            'signature_image' => [$sigRule, 'file', 'mimes:png,jpg,jpeg,webp,gif,svg', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'signer_name.required' => 'El nombre completo del firmante es obligatorio.',
            'position_title.required' => 'El cargo o título del firmante es obligatorio.',
            'seal_image.required' => 'Debe adjuntar la imagen del sello oficial que acompaña la firma.',
            'seal_image.mimes' => 'El sello oficial debe estar en formato PNG, JPG, WEBP, GIF o SVG.',
            'signature_image.required' => 'Debe adjuntar la imagen de la firma.',
            'signature_image.mimes' => 'La firma debe estar en formato PNG, JPG, WEBP, GIF o SVG.',
            'course_ids.*.exists' => 'Uno de los cursos seleccionados no es válido.',
        ];
    }
}
