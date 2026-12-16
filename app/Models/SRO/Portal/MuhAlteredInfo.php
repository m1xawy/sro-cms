<?php

namespace App\Models\SRO\Portal;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MuhAlteredInfo extends Model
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
    protected $table = 'dbo.MUH_AlteredInfo';

    /**
     * The table primary Key
     *
     * Composite key in the database: JID, AlterationDate.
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
        'AlterationDate',
        'LastName',
        'FirstName',
        'EmailAddr',
        'EmailReceptionStatus',
        'EmailCertificationStatus',
        'UserIP',
        'CountryCode',
        'NickName',
        'ATypeCode',
        'CountryCodeChangingStatus',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [];

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The portal account these altered details belong to.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function muUser()
    {
        return $this->belongsTo(MuUser::class, 'JID', 'JID');
    }

    /**
     * Record the profile details altered during registration.
     *
     * @param  int  $jid
     * @param  string  $username
     * @param  string  $email
     * @param  int|string  $bip  Binary IP value (ip2long result) for the UserIP column.
     * @return static
     */
    public static function setAlteredInfo($jid, $username, $email, $bip)
    {
        if (config('global.register_confirm')) {
            $EmailReceptionStatus = 'N';
            $EmailCertificationStatus = 'N';

        } else {
            $EmailReceptionStatus = 'Y';
            $EmailCertificationStatus = 'Y';
        }

        return self::create([
            'JID' => $jid,
            'AlterationDate' => now(),
            'LastName' => $username,
            'FirstName' => $username,
            'EmailAddr' => $email,
            'EmailReceptionStatus' => $EmailReceptionStatus,
            'EmailCertificationStatus' => $EmailCertificationStatus,
            'UserIP' => $bip,
            'CountryCode' => 'EG',
            'NickName' => $username,
            'ATypeCode' => 1,
            'CountryCodeChangingStatus' => 'N',
        ]);
    }
}
