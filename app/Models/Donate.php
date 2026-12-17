<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Donate extends Model
{
    /**
     * The database connection for the model.
     *
     * @var string
     */
    protected $connection = 'sqlsrv';

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'donates';

    /**
     * The primary key for the model.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'method',
        'transaction_id',
        'status',
        'amount',
        'type',
        'value',
        'desc',
        'jid',
        'ip',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'amount' => 'integer',
        'type' => 'integer',
        'value' => 'integer',
        'jid' => 'integer',
    ];

    /**
     * Status stored for a completed transaction.
     *
     * @var string
     */
    public const STATUS_SUCCESS = 'success';

    /**
     * Status stored while a transaction is being credited.
     *
     * @var string
     */
    public const STATUS_PROCESSING = 'processing';

    /**
     * Status stored for a pending transaction.
     *
     * @var string
     */
    public const STATUS_PENDING = 'pending';

    /**
     * Status stored for a failed transaction.
     *
     * @var string
     */
    public const STATUS_FAILED = 'failed';

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    /**
     * Register cache invalidation hooks for the donation total.
     */
    protected static function booted()
    {
        static::saved(fn () => Cache::forget('donate_sum'));
        static::deleted(fn () => Cache::forget('donate_sum'));
    }

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The website user that owns the donation.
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
     * Record a donation or reward transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public static function log(array $data): static
    {
        return self::create([
            'method' => $data['method'] ?? 'unknown',
            'transaction_id' => (string) ($data['transaction_id'] ?? Str::uuid()),
            'status' => $data['status'] ?? self::STATUS_SUCCESS,
            'amount' => $data['amount'] ?? 0,
            'type' => $data['type'] ?? 0,
            'value' => $data['value'] ?? 0,
            'desc' => $data['desc'] ?? '',
            'jid' => $data['jid'] ?? 0,
            'ip' => $data['ip'] ?? request()->ip() ?? '0.0.0.0',
        ]);
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Cached total amount of completed donations.
     *
     * @return int|float
     */
    public static function getDonateSum()
    {
        return Cache::remember('donate_sum', 60, function () {
            return self::where('status', self::STATUS_SUCCESS)
                ->where('amount', '>', 0)
                ->sum('amount');
        });
    }
}
