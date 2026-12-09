<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CertificateSignature extends Model
{
    /**
     * Role key that identifies the principal signatory (Director General).
     */
    public const DIRECTOR_ROLE_KEY = 'director';

    protected $fillable = [
        'role_key',
        'signer_name',
        'position_title',
        'institution_label',
        'seal_path',
        'signature_path',
        'seal_position',
        'applies_to_all_courses',
        'display_order',
        'is_active',
    ];

    protected $appends = [
        'seal_url',
        'signature_url',
        'is_director',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'applies_to_all_courses' => 'boolean',
            'display_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Courses assigned to this signatory & official seal.
     */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'certificate_signature_course', 'certificate_signature_id', 'course_id')
            ->withTimestamps();
    }

    /**
     * Signatures enabled for certificates: active and with both the signature and seal images uploaded.
     */
    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereNotNull('signature_path')
            ->where('signature_path', '!=', '')
            ->whereNotNull('seal_path')
            ->where('seal_path', '!=', '');
    }

    /**
     * Enabled signatures that are either global or explicitly selected for the given course.
     */
    public function scopeEnabledForCourse(Builder $query, ?int $courseId): Builder
    {
        return $query->enabled()
            ->where(function (Builder $scopeQuery) use ($courseId) {
                $scopeQuery->where('applies_to_all_courses', true);

                if ($courseId) {
                    $scopeQuery->orWhereHas('courses', fn (Builder $courseQuery) => $courseQuery->where('courses.id', $courseId));
                }
            });
    }

    /**
     * Order signatures as they appear on certificates: Director General first, then by display order.
     */
    public function scopeOrderedForCertificate(Builder $query): Builder
    {
        return $query->orderByRaw('CASE WHEN role_key = ? THEN 0 ELSE 1 END', [self::DIRECTOR_ROLE_KEY])
            ->orderBy('display_order')
            ->orderBy('id');
    }

    /**
     * Whether this signatory is the Director General (principal signature).
     */
    public function getIsDirectorAttribute(): bool
    {
        return $this->role_key === self::DIRECTOR_ROLE_KEY;
    }

    /**
     * Public URL for the official seal image.
     */
    public function getSealUrlAttribute(): string
    {
        return self::resolveAssetUrl($this->seal_path);
    }

    /**
     * Public URL for the signature image.
     */
    public function getSignatureUrlAttribute(): string
    {
        return self::resolveAssetUrl($this->signature_path);
    }

    /**
     * Resolve an asset path (public/ or storage/public) into a browser URL.
     */
    public static function resolveAssetUrl(?string $path): string
    {
        if (empty($path)) {
            return '';
        }

        if (Str::startsWith($path, ['http://', 'https://', 'data:'])) {
            return $path;
        }

        $clean = ltrim($path, '/');

        if (Str::startsWith($clean, ['images/', 'img/', 'storage/'])) {
            return asset($clean);
        }

        return asset('storage/'.$clean);
    }

    /**
     * Resolve an asset path into an inline Base64 data URI for reliable print/PDF rendering.
     */
    public static function resolveAssetDataUri(?string $path): string
    {
        if (empty($path)) {
            return '';
        }

        if (Str::startsWith($path, 'data:')) {
            return $path;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        $clean = ltrim($path, '/');
        $candidates = [];

        if (Str::startsWith($clean, ['images/', 'img/'])) {
            $candidates[] = public_path($clean);
        } else {
            $storageRelative = Str::startsWith($clean, 'storage/')
                ? substr($clean, strlen('storage/'))
                : $clean;
            $candidates[] = Storage::disk('public')->path($storageRelative);
            $candidates[] = public_path($clean);
        }

        foreach ($candidates as $fullPath) {
            if (is_file($fullPath) && is_readable($fullPath)) {
                $mime = mime_content_type($fullPath) ?: 'image/png';
                $contents = file_get_contents($fullPath);
                if ($contents !== false) {
                    return 'data:'.$mime.';base64,'.base64_encode($contents);
                }
            }
        }

        return self::resolveAssetUrl($path);
    }

    /**
     * Convert this record into the standardized signatory payload used by print templates.
     *
     * @return array{id: int|null, role_key: string, name: string, title: string, institution: string, seal_position: string, seal_src: string, signature_src: string, seal_url: string, signature_url: string}
     */
    public function toSignatoryPayload(): array
    {
        $roleKey = trim((string) ($this->role_key ?: Str::slug((string) $this->position_title, '_')));
        if ($roleKey === '') {
            $roleKey = 'signatory';
        }

        $sealPos = in_array($this->seal_position, ['left', 'right'], true)
            ? $this->seal_position
            : 'left';

        return [
            'id' => $this->id,
            'role_key' => $roleKey,
            'name' => $this->signer_name,
            'title' => $this->position_title,
            'institution' => $this->institution_label ?: '',
            'seal_position' => $sealPos,
            'seal_src' => self::resolveAssetDataUri($this->seal_path),
            'signature_src' => self::resolveAssetDataUri($this->signature_path),
            'seal_url' => $this->seal_url,
            'signature_url' => $this->signature_url,
        ];
    }
}
