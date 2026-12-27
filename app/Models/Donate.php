<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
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
        static::saved(fn () => Cache::forget('donate_sum_usd'));
        static::deleted(fn () => Cache::forget('donate_sum_usd'));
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
     * Cached total amount of completed donations converted to USD.
     *
     * @return float
     */
    public static function getDonateSum()
    {
        return Cache::remember('donate_sum_usd', 60, function () {
            $rows = self::where('status', self::STATUS_SUCCESS)
                ->where('amount', '>', 0)
                ->selectRaw('method, SUM(amount) as total')
                ->groupBy('method')
                ->get();

            $rates = self::getUsdExchangeRates();
            $total = 0.0;

            foreach ($rows as $row) {
                $currency = self::currencyForMethod((string) $row->method);
                $code = $currency === 'TL' ? 'TRY' : $currency;
                $rate = $rates[$code] ?? $rates[$currency] ?? ($currency === 'USD' ? 1.0 : 0.0);

                $total += (float) $row->total * $rate;
            }

            return round($total, 2);
        });
    }

    /**
     * Resolve the currency used by a donation method.
     */
    private static function currencyForMethod(string $method): string
    {
        foreach (config('donate', []) as $gateway) {
            if (! is_array($gateway)) {
                continue;
            }

            foreach ([$gateway['name'] ?? null, $gateway['route'] ?? null] as $name) {
                if ($name && strcasecmp((string) $name, $method) === 0) {
                    return strtoupper((string) ($gateway['currency'] ?? 'USD'));
                }
            }
        }

        return match (strtolower($method)) {
            'fawaterk' => 'EGP',
            'maxicard', 'hipocard', 'hipopay' => 'TL',
            default => 'USD',
        };
    }

    /**
     * USD value of one unit for each currency, refreshed daily.
     *
     * @return array<string, float>
     */
    private static function getUsdExchangeRates(): array
    {
        return Cache::remember('donate_usd_rates', 86400, function () {
            $fallback = [
                'USD' => 1.0,
                'EGP' => 0.0205,
                'TRY' => 0.0290,
                'EUR' => 1.08,
            ];

            $currencies = array_keys($fallback);
            foreach (config('donate', []) as $gateway) {
                if (is_array($gateway) && ! empty($gateway['currency'])) {
                    $currencies[] = strtoupper((string) $gateway['currency']);
                }
            }
            $currencies = array_values(array_unique($currencies));

            try {
                $response = Http::timeout(4)->get('https://open.er-api.com/v6/latest/USD');

                if ($response->successful() && is_array($response->json('rates'))) {
                    $apiRates = array_change_key_case($response->json('rates'), CASE_UPPER);
                    $rates = $fallback;

                    foreach ($currencies as $code) {
                        $apiCode = $code === 'TL' ? 'TRY' : $code;
                        $perUsd = $apiRates[$apiCode] ?? $apiRates[$code] ?? null;

                        if (is_numeric($perUsd) && $perUsd > 0) {
                            $rates[$code] = 1 / (float) $perUsd;
                        }
                    }

                    return $rates;
                }
            } catch (\Throwable) {
                // Fall back to static rates when the API is unavailable.
            }

            return $fallback;
        });
    }
}
