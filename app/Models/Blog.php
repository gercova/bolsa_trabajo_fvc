<?php

namespace App\Models;

use App\Support\HtmlSanitizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class Blog extends Model
{
    protected $table = 'blogs';

    protected $primaryKey = 'id';

    protected $fillable = [
        'title',
        'slug',
        'content',
        'details',
        'is_published',
    ];

    protected $casts = [
        'is_published' => 'boolean',
    ];

    protected $appends = [
        'cover_image_url',
        'excerpt_text',
        'formatted_date',
        'reading_time',
    ];

    public function getCoverImageUrlAttribute(): ?string
    {
        return $this->coverImage();
    }

    public function getExcerptTextAttribute(): string
    {
        return $this->excerpt(160);
    }

    public function getFormattedDateAttribute(): ?string
    {
        return $this->created_at ? $this->created_at->locale('es')->isoFormat('D MMM YYYY') : null;
    }

    public function getReadingTimeAttribute(): int
    {
        $wordCount = str_word_count(HtmlSanitizer::toPlainText($this->content));

        return max(1, (int) ceil($wordCount / 200));
    }

    /** Returns a plain-text excerpt of the content. */
    public function excerpt(int $limit = 150): string
    {
        return Str::limit(HtmlSanitizer::toPlainText($this->content), $limit);
    }

    /** Cover image (principal image first, fallback to first attached image). */
    public function coverImage(): ?string
    {
        $images = $this->relationLoaded('images') ? $this->images : $this->images()->get();
        $img = $images->firstWhere('is_main', true) ?? $images->first();

        return $img ? ($img->url ?: asset('storage/'.$img->path)) : null;
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable')
            ->orderByDesc('is_main')
            ->orderBy('id');
    }
}
