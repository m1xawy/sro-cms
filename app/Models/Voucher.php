<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Voucher extends Model
{
    /**
     * Status stored for an unused voucher.
     *
     * @var string
     */
    public const STATUS_UNUSED = 'Unused';

    /**
     * Status stored for a redeemed voucher.
     *
     * @var string
     */
    public const STATUS_USED = 'Used';

    /**
     * Status stored for a disabled voucher.
     *
     * @var string
     */
    public const STATUS_DISABLED = 'Disabled';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'code',
        'amount',
        'type',
        'valid_date',
        'jid',
        'status',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'amount' => 'integer',
        'type' => 'integer',
        'jid' => 'integer',
        'valid_date' => 'datetime',
    ];

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    /**
     * Invalidate the cached voucher list of both the old and new owner.
     */
    protected static function booted()
    {
        static::saved(function (self $voucher) {
            if ($voucher->jid !== null) {
                Cache::forget("vouchers_user_{$voucher->jid}");
            }

            if ($voucher->getOriginal('jid') !== null) {
                Cache::forget("vouchers_user_{$voucher->getOriginal('jid')}");
            }
        });

        static::deleted(function (self $voucher) {
            if ($voucher->jid !== null) {
                Cache::forget("vouchers_user_{$voucher->jid}");
            }
        });
    }

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The user who redeemed the voucher.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'jid', 'jid');
    }

    // ---------------------------------------------------------------------
    // Accessors
    // ---------------------------------------------------------------------

    /**
     * Human-readable silk type for the configured server version.
     */
    public function getTypeNameAttribute(): string
    {
        if (config('global.server.version') === 'vSRO') {
            return match ($this->type) {
                1 => 'Gift',
                2 => 'Point',
                default => 'Normal',
            };
        }

        return $this->type === 3 ? 'Premium' : 'Normal';
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Vouchers redeemed by a user, cached for a short period.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getUserVoucher(int $jid): Collection
    {
        return Cache::remember("vouchers_user_{$jid}", config('global.cache.account_info', 600), function () use ($jid) {
            return self::where('jid', $jid)->latest('updated_at')->get();
        });
    }
}
