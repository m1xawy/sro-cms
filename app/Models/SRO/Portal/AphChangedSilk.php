<?php

namespace App\Models\SRO\Portal;

use App\Models\SRO\Account\SkSilkChangeByWeb;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AphChangedSilk extends Model
{
    use HasFactory;

    /**
     * The Database connection name for the model.
     *
     * @var string
     */
    protected $connection = 'portal';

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
    protected $table = 'dbo.APH_ChangedSilk';

    /**
     * The table primary Key
     *
     * @var string
     */
    protected $primaryKey = 'CSID';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'InvoiceID',
        'PTInvoiceID',
        'JID',
        'RemainedSilk',
        'ChangedSilk',
        'SilkType',
        'SellingTypeID',
        'ChangeDate',
        'AvailableDate',
        'AvailableStatus',
    ];

    /**
     * Register model events that keep the cached totals and history in sync.
     */
    protected static function booted()
    {
        static::saved(fn () => Cache::forget('isro_silk_sum'));
        static::deleted(fn () => Cache::forget('isro_silk_sum'));
        static::saved(fn (self $model) => Cache::forget("account_info_donate_history_{$model->JID}"));
        static::deleted(fn (self $model) => Cache::forget("account_info_donate_history_{$model->JID}"));
    }

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The portal account that owns this silk change record.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function muUser()
    {
        return $this->belongsTo(MuUser::class, 'JID', 'JID');
    }

    // ---------------------------------------------------------------------
    // Static write (create / update)
    // ---------------------------------------------------------------------

    /**
     * Create a new available silk balance snapshot for the account.
     *
     * @param  int|string  $jid
     * @param  int  $type
     * @param  int  $amount  The balance to make available.
     * @return static
     */
    public static function setChangedSilk($jid, $type, $amount)
    {
        return self::create([
            'JID' => $jid,
            'PTInvoiceID' => null,
            'RemainedSilk' => $amount,
            'ChangedSilk' => 0,
            'SilkType' => $type,
            'SellingTypeID' => 2,
            'ChangeDate' => now(),
            'AvailableDate' => now()->addYears(10),
            'AvailableStatus' => 'Y',
        ]);
    }

    /**
     * Apply a silk change, retiring older snapshots and logging the result.
     *
     * @param  int|string  $jid
     * @param  int  $type
     * @param  int  $amount
     * @return int The new balance.
     */
    public static function updateChangedSilk($jid, $type, $amount)
    {
        return DB::connection('portal')->transaction(function () use ($jid, $type, $amount) {
            $oldAmount = self::getChangedSilk($jid, $type);
            $newAmount = max(0, $oldAmount + $amount);

            self::where('JID', $jid)->where('SilkType', $type)->update(['AvailableStatus' => 'N']);

            self::setChangedSilk($jid, $type, $newAmount);

            SkSilkChangeByWeb::setSilkChange($jid, $newAmount, $amount, $type, 4);

            Cache::forget("mu_user_silk_{$jid}");
            Cache::forget("account_info_donate_history_{$jid}");

            return $newAmount;
        });
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Total available silk of a type for the portal account.
     *
     * @param  int|string  $jid
     * @param  int  $type  1 = normal, 3 = premium.
     * @return int
     */
    public static function getChangedSilk($jid, $type = 1)
    {
        return (int) self::where('JID', $jid)->where('AvailableStatus', 'Y')->where('SilkType', $type)->sum('RemainedSilk');
    }

    /**
     * Total premium silk held by all portal accounts, cached briefly.
     *
     * @return int
     */
    public static function sumChangedSilk()
    {
        return Cache::remember('isro_silk_sum', 600, function () {
            try {
                return (int) self::selectRaw('SUM(CAST(RemainedSilk AS BIGINT)) as total')->where('SilkType', 3)->where('AvailableStatus', 'Y')->value('total');
            } catch (\Exception $e) {
                return 0;
            }
        });
    }

    /**
     * Paginated silk change history for the account, cached as a full list.
     *
     * @param  int|string  $jid
     * @param  int  $paginate
     * @param  int  $page
     */
    public static function getSilkHistory($jid, $paginate = 10, $page = 1): LengthAwarePaginator
    {
        $data = Cache::remember("account_info_donate_history_{$jid}", config('global.cache.account_info', 600), function () use ($jid) {
            return self::select(
                'M_CPItem.CPItemCode',
                'M_CPItem.CPItemName',
                'APH_ChangedSilk.PTInvoiceID',
                'APH_ChangedSilk.RemainedSilk',
                'APH_ChangedSilk.ChangedSilk',
                'APH_ChangedSilk.SilkType',
                'APH_ChangedSilk.ChangeDate',
                'APH_ChangedSilk.AvailableStatus'
            )
                ->leftJoin('APH_CPItemSaleDetails', 'APH_CPItemSaleDetails.PTInvoiceID', '=', 'APH_ChangedSilk.PTInvoiceID')
                ->leftJoin('M_CPItem', 'M_CPItem.CPItemID', '=', 'APH_CPItemSaleDetails.CPItemID')
                ->where('APH_ChangedSilk.JID', $jid)
                ->orderBy('APH_ChangedSilk.ChangeDate', 'desc')
                ->get();
        });

        return new LengthAwarePaginator(
            $data->forPage($page, $paginate)->values(),
            $data->count(),
            $paginate,
            $page,
            [
                'path' => request()->url(),
                'query' => request()->query(),
            ]
        );
    }
}
