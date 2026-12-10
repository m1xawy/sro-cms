<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Download extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'desc',
        'url',
        'image',
        'category',
    ];

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    /**
     * Normalize the description and clear the cached list on changes.
     */
    protected static function booted()
    {
        static::saving(function (self $download) {
            if ($download->desc === null) {
                $download->desc = '';
            }
        });

        static::saved(fn () => Cache::forget('download'));
        static::deleted(fn () => Cache::forget('download'));
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * All downloads, cached until the download list changes.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getDownloads()
    {
        return Cache::rememberForever('download', function () {
            return self::all();
        });
    }
}
