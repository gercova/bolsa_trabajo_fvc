<?php

namespace App\Http\Requests;

use App\Models\JobVacancySubmission;
use Illuminate\Foundation\Http\FormRequest;

class JobVacancySubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Public employer submissions via the public route do not require authentication.
        if ($this->routeIs('job-submissions.store')) {
            return true;
        }

        return JobVacancySubmission::userCanManage($this->user());
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'company_ruc' => $this->filled('company_ruc') ? trim((string) $this->input('company_ruc')) : null,
            'contact_phone' => $this->filled('contact_phone') ? trim((string) $this->input('contact_phone')) : null,
            'study_program_id' => $this->filled('study_program_id') ? (int) $this->input('study_program_id') : null,
            'contract_type' => $this->filled('contract_type') ? trim((string) $this->input('contract_type')) : null,
            'salary_range' => $this->filled('salary_range') ? trim((string) $this->input('salary_range')) : null,
            'application_deadline' => $this->filled('application_deadline') ? $this->input('application_deadline') : null,
            'application_url' => $this->filled('application_url') ? trim((string) $this->input('application_url')) : null,
            'modality' => $this->filled('modality') ? trim((string) $this->input('modality')) : 'Presencial',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $deadlineRules = ['nullable', 'date'];
        if ($this->routeIs('job-submissions.store')) {
            $deadlineRules[] = 'after_or_equal:today';
        }

        return [
            'title' => ['required', 'string', 'max:255'],
            'company' => ['required', 'string', 'max:255'],
            'company_ruc' => ['nullable', 'string', 'regex:/^\d{11}$/'],
            'contact_name' => ['required', 'string', 'max:180'],
            'contact_email' => ['required', 'email:rfc', 'max:180'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'location' => ['required', 'string', 'max:255'],
            'study_program_id' => ['nullable', 'integer', 'exists:study_programs,id'],
            'modality' => ['required', 'string', 'in:Presencial,Semipresencial,Remoto'],
            'contract_type' => ['nullable', 'string', 'in:Tiempo Completo,Medio Tiempo,Prácticas Preprofesionales,Prácticas Profesionales,Por Locación / Proyecto'],
            'salary_range' => ['nullable', 'string', 'max:120'],
            'application_deadline' => $deadlineRules,
            'application_url' => ['nullable', 'url', 'max:500'],
            'description' => ['required', 'string', 'max:65535'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'El título de la oferta laboral es obligatorio.',
            'title.max' => 'El título no debe superar los 255 caracteres.',
            'company.required' => 'El nombre de la empresa o institución es obligatorio.',
            'company_ruc.regex' => 'El RUC debe contener exactamente 11 dígitos numéricos.',
            'contact_name.required' => 'El nombre de la persona de contacto es obligatorio.',
            'contact_email.required' => 'El correo electrónico de contacto es obligatorio.',
            'contact_email.email' => 'Ingrese un correo electrónico de contacto válido.',
            'location.required' => 'La ubicación de la vacante es obligatoria.',
            'study_program_id.exists' => 'El programa de estudios seleccionado no es válido.',
            'modality.required' => 'La modalidad de trabajo es obligatoria.',
            'modality.in' => 'Seleccione una modalidad válida (Presencial, Semipresencial o Remoto).',
            'contract_type.in' => 'El tipo de contrato seleccionado no es válido.',
            'application_deadline.date' => 'La fecha límite debe ser una fecha válida.',
            'application_deadline.after_or_equal' => 'La fecha límite de postulación debe ser igual o posterior a hoy.',
            'application_url.url' => 'El enlace de postulación debe ser una URL válida (ej. https://empresa.com/postular).',
            'description.required' => 'La descripción del puesto y los requisitos son obligatorios.',
        ];
    }
}
