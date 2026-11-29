<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Tag extends Model
{
    /** Most tags a single post may carry. */
    public const MAX_PER_POST = 5;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
    ];

    /**
     * Get the posts carrying this tag.
     */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class)->withTimestamps();
    }

    /**
     * Clean up tag names typed by a member: trim, drop a leading '#', squeeze spaces and
     * remove duplicates (case-insensitive), keeping the first spelling.
     *
     * @param  array<int, mixed>  $names
     * @return Collection<int, string>
     */
    public static function cleanNames(array $names): Collection
    {
        return collect($names)
            ->map(fn ($name) => Str::of((string) $name)->trim()->ltrim('#')->squish()->toString())
            ->filter(fn (string $name) => $name !== '' && Str::slug($name) !== '')
            ->unique(fn (string $name) => Str::slug($name))
            ->take(self::MAX_PER_POST)
            ->values();
    }

    /**
     * Find or create the tags for the given names and return their ids.
     *
     * @param  array<int, mixed>  $names
     * @return list<int>
     */
    public static function idsFor(array $names): array
    {
        return self::cleanNames($names)
            ->map(fn (string $name) => self::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name])->id)
            ->all();
    }
}
