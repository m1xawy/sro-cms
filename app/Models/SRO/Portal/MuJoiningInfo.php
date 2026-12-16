<?php

namespace App\Models\SRO\Portal;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MuJoiningInfo extends Model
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
    protected $table = 'dbo.MU_JoiningInfo';

    /**
     * The table primary Key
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
        'UserIP',
        'JoiningDate',
        'CountryCode',
        'JoiningPath',
    ];

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The portal account these joining details belong to.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function muUser()
    {
        return $this->belongsTo(MuUser::class, 'JID', 'JID');
    }

    /**
     * Store the registration source details for a portal account.
     *
     * @param  int  $jid
     * @param  int|string  $bip  Binary IP value (ip2long result) for the UserIP column.
     * @return static
     */
    public static function setJoiningInfo($jid, $bip)
    {
        return self::create([
            'JID' => $jid,
            'UserIP' => $bip,
            'JoiningDate' => now(),
            'CountryCode' => 'EG',
            'JoiningPath' => 'JOYMAX',
        ]);
    }
}
