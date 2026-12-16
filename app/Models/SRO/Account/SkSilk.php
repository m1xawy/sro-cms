<?php

namespace App\Models\SRO\Account;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SkSilk extends Model
{
    /**
     * The Database connection name for the model.
     *
     * @var string
     */
    protected $connection = 'account';

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'dbo.SK_Silk';

    /**
     * The table primary Key
     *
     * @var string JID
     */
    protected $primaryKey = 'JID';

    /**
     * Indicates if the IDs are auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'JID',
        'silk_own',
        'silk_gift',
        'silk_point',
    ];

    /**
     * Register model events that keep the cached silk total in sync.
     */
    protected static function booted()
    {
        static::saved(fn () => Cache::forget('vsro_silk_sum'));
        static::deleted(fn () => Cache::forget('vsro_silk_sum'));
    }

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The game account that owns this silk balance.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function tbUser()
    {
        return $this->belongsTo(TbUser::class, 'JID', 'JID');
    }

    /**
     * Create the balance row when missing, then increment the requested silk type.
     *
     * @param  int|string  $jid
     * @param  int  $type  0 = own, 1 = gift, 2 = point.
     * @param  int  $amount
     * @return int
     */
    public static function setSkSilk($jid, $type, $amount)
    {
        $silkTypes = [
            '0' => 'silk_own',
            '1' => 'silk_gift',
            '2' => 'silk_point',
        ];

        self::firstOrCreate(
            ['JID' => $jid],
            [
                'silk_own' => 0,
                'silk_gift' => 0,
                'silk_point' => 0,
            ]
        );

        $updated = self::where('JID', $jid)->increment($silkTypes[$type] ?? 'silk_own', $amount);

        Cache::forget("tb_user_silk_{$jid}");
        Cache::forget('vsro_silk_sum');

        return $updated;
    }

    /**
     * Purchase silk through the game server CGI stored procedure.
     *
     * @param  string  $username
     * @param  int  $amount
     * @param  int  $pkgId
     * @param  int|float  $price
     * @param  string  $orderId
     * @return true|string True on success, otherwise the procedure result code.
     */
    public static function setSkSilkLive($username, $amount, $pkgId = 0, $price = 0, $orderId = 'Website')
    {
        $result = DB::connection('account')->select('
            EXEC ['.DB::connection('account')->getDatabaseName().'].[CGI].[CGI_WebPurchaseSilk]
                @OrderID = ?,
                @UserID = ?,
                @PkgID = ?,
                @NumSilk = ?,
                @Price = ?
        ', [$orderId, $username, $pkgId, $amount, $price]);

        $status = $result[0]->Result ?? null;

        return $status === 'SUCCESS' ? true : $status;
    }

    /**
     * Apply a silk change and record it in the purchase and change logs.
     *
     * @param  int|string  $jid
     * @param  int  $type
     * @param  int  $amount
     * @return int The new balance.
     */
    public static function updateSkSilk($jid, $type, $amount)
    {
        return DB::connection('account')->transaction(function () use ($jid, $type, $amount) {
            $oldAmount = self::getSkSilk($jid, $type);
            $newAmount = max(0, $oldAmount + $amount);

            self::setSkSilk($jid, $type, $newAmount - $oldAmount);

            SkSilkBuyList::setSilkBuyList($jid, $amount, $newAmount, $type);
            SkSilkChangeByWeb::setSilkChange($jid, $newAmount, $amount, $type);

            Cache::forget("tb_user_silk_{$jid}");

            return $newAmount;
        });
    }

    /**
     * Read the current balance of a silk type for an account.
     *
     * @param  int|string  $jid
     * @param  int  $type  0 = own, 1 = gift, 2 = point.
     * @return int
     */
    public static function getSkSilk($jid, $type)
    {
        $silkTypes = [
            '0' => 'silk_own',
            '1' => 'silk_gift',
            '2' => 'silk_point',
        ];

        return (int) self::where('JID', $jid)->lockForUpdate()->value($silkTypes[$type] ?? 'silk_own');
    }

    /**
     * Total silk held by all accounts, cached for a short period.
     *
     * @return int
     */
    public static function sumSkSilk()
    {
        return Cache::remember('vsro_silk_sum', 600, function () {
            try {
                return (int) self::selectRaw('SUM(CAST(silk_own AS BIGINT)) as total')->value('total');
            } catch (\Exception $e) {
                return 0;
            }
        });
    }
}
