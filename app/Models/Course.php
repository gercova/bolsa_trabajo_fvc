<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    protected $fillable = [
        'name',
        'description',
        'certificate_type',
        'study_program_id',
        'event_name',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class, 'study_program_id', 'id');
    }

    public function modules(): HasMany
    {
        return $this->hasMany(Module::class, 'course_id', 'id');
    }

    public function itineraries(): HasMany
    {
        return $this->hasMany(Itinerary::class, 'course_id', 'id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class, 'course_id', 'id');
    }

    public function certificateSignatures(): BelongsToMany
    {
        return $this->belongsToMany(CertificateSignature::class, 'certificate_signature_course', 'course_id', 'certificate_signature_id')
            ->withTimestamps();
    }

    public function isTraining(): bool
    {
        if ($this->isBasicEnglish() || $this->isSmartOffice()) {
            return false;
        }

        return $this->certificate_type === 'capacitacion';
    }

    public function isSmartOffice(): bool
    {
        $searchTerms = ['oficina administrativa', 'inteligente 4.0', 'smart administrative office', 'oficina inteligente'];
        $courseName = mb_strtolower($this->name ?? '', 'UTF-8');
        $desc = mb_strtolower($this->description ?? '', 'UTF-8');
        $certType = mb_strtolower($this->certificate_type ?? '', 'UTF-8');

        if ($certType === 'oficina_4_0' || $certType === 'asistencia_administrativa') {
            return true;
        }

        foreach ($searchTerms as $term) {
            if (str_contains($courseName, $term) || str_contains($desc, $term)) {
                return true;
            }
        }

        return false;
    }

    public function isBasicEnglish(): bool
    {
        $searchTerms = ['inglés', 'ingles', 'english'];
        $courseName = mb_strtolower($this->name ?? '', 'UTF-8');
        $desc = mb_strtolower($this->description ?? '', 'UTF-8');
        $certType = mb_strtolower($this->certificate_type ?? '', 'UTF-8');

        foreach ($searchTerms as $term) {
            if (str_contains($courseName, $term) || str_contains($desc, $term)) {
                return true;
            }
        }

        return $certType === 'ingles' || $certType === 'basic_english';
    }
}
