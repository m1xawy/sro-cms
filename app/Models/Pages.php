<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Pages extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'title',
        'slug',
        'content',
        'active',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'active' => 'boolean',
    ];

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    /**
     * Invalidate cached page navigation and views on changes.
     */
    protected static function booted()
    {
        static::saved(function (self $page) {
            Cache::forget('pages');
            Cache::forget('pages_view_'.$page->slug);

            if ($page->wasChanged('slug') && $page->getOriginal('slug')) {
                Cache::forget('pages_view_'.$page->getOriginal('slug'));
            }
        });

        static::deleted(function (self $page) {
            Cache::forget('pages');
            Cache::forget('pages_view_'.$page->slug);
        });
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Cached active pages with all columns.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getPages()
    {
        return Cache::rememberForever('pages', function () {
            return self::where('active', true)->get();
        });
    }

    /**
     * Cached active page matching the given slug.
     *
     * @return static|null
     */
    public static function getPage($slug)
    {
        return Cache::rememberForever("pages_view_{$slug}", function () use ($slug) {
            return self::where('active', true)
                ->where('slug', $slug)
                ->first();
        });
    }

    /**
     * Build a unique slug for the title, including soft-deleted rows.
     */
    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'page';
        $slug = $base;
        $suffix = 1;

        while (self::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base.'-'.(++$suffix);
        }

        return $slug;
    }
}
