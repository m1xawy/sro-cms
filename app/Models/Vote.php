<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class Vote extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'jid',
        'site',
        'ip',
        'fingerprint',
        'expire',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'jid' => 'integer',
        'expire' => 'datetime',
    ];

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    /**
     * Invalidate the cached vote total when a vote is saved or deleted.
     */
    protected static function booted()
    {
        static::saved(fn () => Cache::forget('votes_count'));
        static::deleted(fn () => Cache::forget('votes_count'));
    }

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The website user who cast the vote.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'jid', 'jid');
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Vote sites with the visitor's active cooldown for each site, if any.
     *
     * @return \Illuminate\Support\Collection<string, object>
     */
    public static function getVotes(?string $ip = null, ?string $fingerprint = null): Collection
    {
        $voteSites = collect(config('vote'));

        if (! $ip || ! $fingerprint) {
            return $voteSites->map(fn (array $site) => (object) [
                ...$site,
                'expire' => null,
            ]);
        }

        $logs = self::whereIn('site', $voteSites->pluck('route'))
            ->where(function ($query) use ($ip, $fingerprint) {
                $query->where('ip', $ip)
                    ->orWhere('fingerprint', $fingerprint);
            })
            ->where('expire', '>', now())
            ->orderBy('expire')
            ->get()
            ->keyBy('site');

        return $voteSites->map(fn (array $site) => (object) [
            ...$site,
            'expire' => $logs->get($site['route'])?->expire,
        ]);
    }

    /**
     * The visitor's active cooldown for a vote site, if any.
     */
    public static function activeVote(string $site, ?string $ip, ?string $fingerprint): ?self
    {
        if (! $ip || ! $fingerprint) {
            return null;
        }

        return self::where('site', $site)
            ->where(function ($query) use ($ip, $fingerprint) {
                $query->where('ip', $ip)
                    ->orWhere('fingerprint', $fingerprint);
            })
            ->where('expire', '>', now())
            ->orderByDesc('expire')
            ->first();
    }

    /**
     * Total number of completed votes, cached for a short period.
     */
    public static function getVotesCount(): int
    {
        return (int) Cache::remember('votes_count', 60, function () {
            return self::whereNotNull('expire')->count();
        });
    }
}
