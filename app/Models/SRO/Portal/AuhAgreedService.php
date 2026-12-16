<?php

namespace App\Models\SRO\Portal;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AuhAgreedService extends Model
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
    protected $table = 'dbo.AUH_AgreedService';

    /**
     * The table primary Key
     *
     * Composite key in the database: JID, ServiceCode, StartDate, EndDate.
     * Eloquent only supports single keys, so JID is used for model metadata.
     *
     * @var string
     */
    protected $primaryKey = 'JID';

    /**
     * Indicates if the primary key is auto-incrementing.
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
        'ServiceCode',
        'StartDate',
        'EndDate',
        'UserIP',
    ];

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The portal account that accepted the service agreement.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function muUser()
    {
        return $this->belongsTo(MuUser::class, 'JID', 'JID');
    }

    /**
     * Record that the portal account accepted the service agreement.
     *
     * @param  int  $jid
     * @param  int|string  $bip  Binary IP value (ip2long result) for the UserIP column.
     * @return static
     */
    public static function setAgreedService($jid, $bip)
    {
        return self::create([
            'JID' => $jid,
            'ServiceCode' => 2,
            'StartDate' => now(),
            'EndDate' => '9999-12-31 00:00:00',
            'UserIP' => $bip,
        ]);
    }
}
