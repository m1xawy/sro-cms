<?php

namespace App\Models\SRO\Portal;

use Illuminate\Database\Eloquent\Model;

class AphCpItemSaleDetails extends Model
{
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
    protected $table = 'dbo.APH_CPItemSaleDetails';

    /**
     * The table primary Key
     *
     * @var string
     */
    protected $primaryKey = 'PTInvoiceID';

    /**
     * Indicates if the primary key is auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The primary key data type.
     *
     * @var string
     */
    protected $keyType = 'string';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'CPJCIInvoiceID',
        'ServiceCode',
        'CPItemCount',
        'Price',
        'SilkType',
        'JCISCode',
        'JID',
        'UserIP',
        'CountryCode',
        'CPPaymentDate',
        'CPItemID',
        'ServerName',
        'CharName',
        'CharID',
    ];

    /**
     * The portal account that owns this sale record.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function muUser()
    {
        return $this->belongsTo(MuUser::class, 'JID', 'JID');
    }

    /**
     * Total silk spent on a type since the start of the period.
     *
     * @param  int  $type  3 = premium.
     * @param  int  $backMonths  Number of completed months to include before the current one.
     */
    public static function getSilkUsage(int $jid, int $type, int $backMonths): int
    {
        return (int) self::where('JID', $jid)
            ->where('CPPaymentDate', '>=', now()->startOfMonth()->subMonths($backMonths))
            ->where('SilkType', $type)
            ->sum('Price');
    }
}
