<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class News extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'author_id',
        'title',
        'slug',
        'image',
        'category',
        'content',
        'published_at',
        'active',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'author_id' => 'integer',
        'published_at' => 'datetime',
        'active' => 'boolean',
    ];

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    /**
     * Assign the current user as author and invalidate cached news pages.
     */
    protected static function booted()
    {
        static::creating(function (self $news) {
            if (! $news->author_id) {
                $news->author_id = Auth::id();
            }
        });

        static::saved(function (self $news) {
            Cache::forget('news');
            Cache::forget('news_view_'.$news->slug);

            if ($news->wasChanged('slug') && $news->getOriginal('slug')) {
                Cache::forget('news_view_'.$news->getOriginal('slug'));
            }
        });

        static::deleted(function (self $news) {
            Cache::forget('news');
            Cache::forget('news_view_'.$news->slug);
        });
    }

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The user who wrote the post.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function author()
    {
        return $this->belongsTo(User::class);
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Published, active posts ordered newest first.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getPosts()
    {
        return Cache::remember('news', 60, function () {
            return self::where('active', true)
                ->where('published_at', '<=', now())
                ->latest('created_at')
                ->get();
        });
    }

    /**
     * A single published, active post by slug.
     *
     * @return static|null
     */
    public static function getPost($slug)
    {
        return Cache::remember("news_view_{$slug}", 60, function () use ($slug) {
            return self::where('active', true)
                ->where('published_at', '<=', now())
                ->where('slug', $slug)
                ->first();
        });
    }

    /**
     * Build a unique slug for the title, including soft-deleted rows.
     */
    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'news';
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
