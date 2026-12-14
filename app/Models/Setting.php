<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Setting extends Model
{
    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * Indicates if the IDs are auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The primary key for the model.
     *
     * @var string
     */
    protected $primaryKey = 'key';

    /**
     * The data type of the primary key.
     *
     * @var string
     */
    protected $keyType = 'string';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = ['key', 'value'];

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    /**
     * Invalidate the item and aggregate caches whenever a setting changes.
     */
    protected static function booted()
    {
        static::saved(function (self $setting) {
            Cache::forget("setting_{$setting->key}");
            Cache::forget('settings_all');

            if ($setting->wasChanged('key') && $setting->getOriginal('key')) {
                Cache::forget("setting_{$setting->getOriginal('key')}");
            }
        });

        static::deleted(function (self $setting) {
            Cache::forget("setting_{$setting->key}");
            Cache::forget('settings_all');
        });
    }

    // ---------------------------------------------------------------------
    // Static write
    // ---------------------------------------------------------------------

    /**
     * Store or update a single setting value.
     */
    public static function set(string $key, mixed $value): self
    {
        return static::updateOrCreate(
            ['key' => $key],
            ['value' => is_array($value) ? json_encode($value) : $value]
        );
    }

    /**
     * Store or update multiple settings atomically.
     *
     * @param  array<string, mixed>  $items
     */
    public static function saveMany(array $items): void
    {
        DB::transaction(function () use ($items) {
            foreach ($items as $key => $value) {
                static::updateOrCreate(
                    ['key' => $key],
                    ['value' => is_array($value) ? json_encode($value) : $value]
                );
            }
        });
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Retrieve a single setting value, falling back to the given default.
     *
     * Reads from the single "settings_all" cache so a value can never get stuck
     * under its own key after the row is deleted or the cache is flushed.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        return static::cached()->get($key) ?? $default;
    }

    /**
     * Cached key/value map of every setting.
     */
    public static function cached(): Collection
    {
        return Cache::rememberForever(
            'settings_all',
            fn () => static::pluck('value', 'key')
        );
    }

    // ---------------------------------------------------------------------
    // Cache helpers
    // ---------------------------------------------------------------------

    /**
     * Clear every cached setting value.
     */
    public static function flushCache(): void
    {
        Cache::forget('settings_all');

        foreach (static::query()->pluck('key') as $key) {
            Cache::forget("setting_{$key}");
        }
    }
}
