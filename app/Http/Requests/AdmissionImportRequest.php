<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdmissionImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
            'default_process' => ['nullable', 'string', 'in:admisión,cepre,matrícula'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Debe seleccionar un archivo Excel o CSV para importar.',
            'file.file' => 'El campo debe ser un archivo válido.',
            'file.mimes' => 'Solo se permiten archivos Excel (.xlsx, .xls) o CSV (.csv).',
            'file.max' => 'El archivo no debe superar los 10 MB.',
            'default_process.in' => 'El tipo de proceso por defecto seleccionado no es válido.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'file' => 'archivo de admisión / CEPRE',
            'default_process' => 'proceso por defecto',
        ];
    }
}
