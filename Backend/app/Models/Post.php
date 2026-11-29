<?php

namespace App\Models;

use App\Observers\PostObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;

#[ObservedBy(PostObserver::class)]
class Post extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'category_id',
        'title',
        'content',
        'religious_reference',
        'scientific_reference',
        'status',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ai_score' => 'integer',
            'ai_checked_at' => 'datetime',
        ];
    }

    /**
     * Delete the post together with any uploaded media files on the public disk.
     */
    public function deleteWithMedia(): void
    {
        foreach ($this->media as $mediaItem) {
            if (! str_starts_with($mediaItem->file_path, 'http://') && ! str_starts_with($mediaItem->file_path, 'https://')) {
                Storage::disk('public')->delete($mediaItem->file_path);
            }
        }

        $this->delete();
    }

    /**
     * Get the author of the post.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the category that the post belongs to.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Get the media attachments associated with the post.
     */
    public function media(): HasMany
    {
        return $this->hasMany(PostMedia::class);
    }

    /**
     * Get all comments on the post.
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Get top-level root comments for the post.
     */
    public function rootComments(): HasMany
    {
        return $this->hasMany(Comment::class)->whereNull('parent_id');
    }

    /**
     * Get the tags the author added to the post.
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->withTimestamps();
    }

    /**
     * Replace the post's tags with the given names. Returns whether anything changed.
     *
     * @param  array<int, mixed>  $names
     */
    public function syncTagNames(array $names): bool
    {
        $changes = $this->tags()->sync(Tag::idsFor($names));

        return collect($changes)->flatten()->isNotEmpty();
    }

    /**
     * Get all reactions on the post.
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(Reaction::class);
    }

    /**
     * Get only 'like' reactions on the post.
     */
    public function likes(): HasMany
    {
        return $this->hasMany(Reaction::class)->where('type', 'like');
    }

    /**
     * Get only 'insightful' reactions on the post.
     */
    public function insightfuls(): HasMany
    {
        return $this->hasMany(Reaction::class)->where('type', 'insightful');
    }

    /**
     * Get all polymorphic reports filed against this post.
     */
    public function reports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable');
    }
}
