<?php

namespace App\Models;

use App\Support\HtmlSanitizer;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class SuccessStory extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'student_name',
        'study_program_id',
        'graduation_year',
        'current_position',
        'company',
        'quote',
        'content',
        'details',
        'is_featured',
        'is_published',
    ];

    protected $appends = [
        'cover_image_url',
        'excerpt_text',
        'formatted_date',
        'reading_time',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'is_published' => 'boolean',
        ];
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable')
            ->orderByDesc('is_main')
            ->orderBy('id');
    }

    public function coverImage(): ?Image
    {
        if ($this->relationLoaded('images')) {
            return $this->images->firstWhere('is_main', true) ?? $this->images->first();
        }

        return $this->images()->first();
    }

    public function getCoverImageUrlAttribute(): ?string
    {
        return $this->coverImage()?->url;
    }

    public function excerpt(int $limit = 150): string
    {
        $source = ! empty($this->quote) ? $this->quote : $this->content;
        $text = HtmlSanitizer::toPlainText($source);

        return Str::limit($text, $limit);
    }

    public function getExcerptTextAttribute(): string
    {
        return $this->excerpt();
    }

    public function getFormattedDateAttribute(): string
    {
        $date = $this->created_at ? Carbon::parse($this->created_at) : Carbon::now();

        return $date->locale('es')->translatedFormat('d M Y');
    }

    public function getReadingTimeAttribute(): string
    {
        $text = trim(
            HtmlSanitizer::toPlainText($this->content)
            .' '.HtmlSanitizer::toPlainText($this->details ?? '')
        );
        $wordCount = str_word_count($text);
        $minutes = max(1, (int) ceil($wordCount / 200));

        return "{$minutes} min de lectura";
    }
}
