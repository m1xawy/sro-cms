<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Error extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'subject',
        'message',
        'jid',
        'ip',
        'created_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'jid' => 'integer',
    ];

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    /**
     * Clear the cached error count whenever an entry is written or removed.
     */
    protected static function booted()
    {
        static::saved(fn () => Cache::forget('error_log_sum'));
        static::deleted(fn () => Cache::forget('error_log_sum'));
    }

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The website user related to the logged error.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'jid', 'jid');
    }

    // ---------------------------------------------------------------------
    // Static write
    // ---------------------------------------------------------------------

    /**
     * Persist an error entry, filling optional fields with safe defaults.
     *
     * @param  array{subject?: string|null, message?: string|null, jid?: int|null, ip?: string|null}  $data
     */
    public static function log(array $data = []): static
    {
        return self::create([
            'subject' => $data['subject'] ?? '',
            'message' => $data['message'] ?? '',
            'jid' => $data['jid'] ?? null,
            'ip' => $data['ip'] ?? null,
            'created_at' => now(),
        ]);
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Cached total number of recorded errors.
     *
     * @return int
     */
    public static function getErrorLogSum()
    {
        return Cache::remember('error_log_sum', 60, function () {
            return self::count();
        });
    }
}
