<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobVacancySubmission extends Model
{
    public const STATUS_PENDING = 'pendiente';

    public const STATUS_APPROVED = 'aprobado';

    public const STATUS_REJECTED = 'rechazado';

    protected $table = 'job_vacancy_submissions';

    protected $fillable = [
        'title',
        'company',
        'company_ruc',
        'contact_name',
        'contact_email',
        'contact_phone',
        'location',
        'study_program_id',
        'modality',
        'contract_type',
        'salary_range',
        'application_deadline',
        'application_url',
        'description',
        'status',
        'review_notes',
        'reviewed_by',
        'reviewed_at',
        'job_offer_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'application_deadline' => 'date:Y-m-d',
            'reviewed_at' => 'datetime',
        ];
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class, 'study_program_id', 'id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'id');
    }

    public function jobOffer(): BelongsTo
    {
        return $this->belongsTo(JobOffer::class, 'job_offer_id', 'id');
    }

    /**
     * Determine whether a given user is an administrator or designated job-board manager.
     */
    public static function userCanManage(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->can('gestionar-trabajos')) {
            return true;
        }

        $allowedRoles = ['Admin', 'Administrador', 'Director', 'Coordinador de Empleabilidad'];

        if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole($allowedRoles)) {
            return true;
        }

        $normalizedRole = mb_strtolower(trim((string) $user->role), 'UTF-8');

        return in_array($normalizedRole, array_map(
            fn (string $role) => mb_strtolower($role, 'UTF-8'),
            $allowedRoles
        ), true);
    }

    /**
     * Format a structured public description when publishing the approved vacancy to the job board.
     */
    public function buildPublishedDescription(): string
    {
        $meta = [];

        if (! empty($this->modality)) {
            $meta[] = 'Modalidad: '.$this->modality;
        }
        if (! empty($this->contract_type)) {
            $meta[] = 'Tipo de contrato: '.$this->contract_type;
        }
        if (! empty($this->salary_range)) {
            $meta[] = 'Remuneración referencial: '.$this->salary_range;
        }
        if ($this->studyProgram) {
            $meta[] = 'Programa sugerido: '.$this->studyProgram->name;
        }
        if ($this->application_deadline) {
            $meta[] = 'Fecha límite de postulación: '.$this->application_deadline->format('d/m/Y');
        }

        $contactParts = [$this->contact_name.' ('.$this->contact_email.')'];
        if (! empty($this->contact_phone)) {
            $contactParts[] = 'Tel: '.$this->contact_phone;
        }
        $meta[] = 'Contacto: '.implode(' - ', $contactParts);

        return trim((string) $this->description)."\n\n".implode("\n", $meta);
    }

    /**
     * Resolve the application URL used when publishing to JobOffer.
     */
    public function buildPublishedUrl(): string
    {
        if (! empty($this->application_url)) {
            return (string) $this->application_url;
        }

        if (! empty($this->contact_email)) {
            return 'mailto:'.$this->contact_email.'?subject='.rawurlencode('Postulación: '.$this->title);
        }

        return '#';
    }
}
