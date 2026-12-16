<?php

namespace App\Models\SRO\Portal;

use App\Models\SRO\Account\TbUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class MuUser extends Model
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
    protected $table = 'dbo.MU_User';

    /**
     * The table primary Key
     *
     * @var string
     */
    protected $primaryKey = 'JID';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'UserID',
        'UserPwd',
        'Gender',
        'Birthday',
        'NickName',
        'CountryCode',
        'AbusingCount',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'UserPwd',
    ];

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The email record linked to the portal account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function muEmail()
    {
        return $this->hasOne(MuEmail::class, 'JID', 'JID');
    }

    /**
     * The altered profile details linked to the portal account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function muAlteredInfo()
    {
        return $this->hasOne(MuhAlteredInfo::class, 'JID', 'JID');
    }

    /**
     * The VIP record linked to the portal account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function muVIPInfo()
    {
        return $this->hasOne(MuVIPInfo::class, 'JID', 'JID');
    }

    /**
     * The service agreements accepted by the portal account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function auhAgreedService()
    {
        return $this->hasMany(AuhAgreedService::class, 'JID', 'JID');
    }

    /**
     * The registration source details for the portal account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function muJoiningInfo()
    {
        return $this->hasOne(MuJoiningInfo::class, 'JID', 'JID');
    }

    /**
     * The silk balance changes belonging to the portal account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function aphChangedSilk()
    {
        return $this->hasMany(AphChangedSilk::class, 'JID', 'JID');
    }

    /**
     * The cash shop sale details belonging to the portal account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function aphCpItemSaleDetails()
    {
        return $this->hasMany(AphCpItemSaleDetails::class, 'JID', 'JID');
    }

    /**
     * The game account linked to the portal account through PortalJID.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function tbUser()
    {
        return $this->hasOne(TbUser::class, 'PortalJID', 'JID');
    }

    // ---------------------------------------------------------------------
    // Accessors
    // ---------------------------------------------------------------------

    /**
     * Current silk and premium silk balance for the portal account.
     *
     * @return object
     */
    public function getGetSilkAttribute()
    {
        return Cache::remember("mu_user_silk_{$this->JID}", config('global.cache.account_info', 600), function () {
            return (object) [
                'PremiumSilk' => AphChangedSilk::getChangedSilk($this->JID, 3),
                'Silk' => AphChangedSilk::getChangedSilk($this->JID, 1),
            ];
        });
    }

    /**
     * Current month and three month silk usage for the portal account.
     *
     * @return object
     */
    public function getGetSilkUsageAttribute()
    {
        return Cache::remember("mu_user_silk_usage_{$this->JID}", config('global.cache.account_info', 600), function () {
            return (object) [
                'MonthUsage' => AphCpItemSaleDetails::getSilkUsage($this->JID, 3, 0),
                'ThreeMonthUsage' => AphCpItemSaleDetails::getSilkUsage($this->JID, 3, 2),
            ];
        });
    }

    /**
     * Cached VIP record for the portal account.
     *
     * @return \App\Models\SRO\Portal\MuVIPInfo|null
     */
    public function getMuVIPInfoAttribute()
    {
        return Cache::remember("mu_user_vip_{$this->JID}", config('global.cache.account_info', 600), function () {
            return $this->muVIPInfo()->first();
        });
    }

    /**
     * Cached email record for the portal account.
     *
     * @return \App\Models\SRO\Portal\MuEmail|null
     */
    public function getMuEmailAttribute()
    {
        return Cache::remember("mu_user_email_{$this->JID}", config('global.cache.account_info', 600), function () {
            return $this->muEmail()->first();
        });
    }

    // ---------------------------------------------------------------------
    // Instance actions
    // ---------------------------------------------------------------------

    /**
     * Current silk balance for the given portal silk type.
     */
    public function getChangedSilk(int $type = 1): int
    {
        return AphChangedSilk::getChangedSilk($this->JID, $type);
    }

    /**
     * Update the portal silk balance and return the new balance.
     */
    public function updateChangedSilk(int $type, $amount): int
    {
        return AphChangedSilk::updateChangedSilk($this->JID, $type, $amount);
    }

    // ---------------------------------------------------------------------
    // Static write
    // ---------------------------------------------------------------------

    /**
     * Create a portal account with the default profile values.
     *
     * @param  string  $username
     * @param  string  $password
     * @return static
     */
    public static function setPortalAccount($username, $password)
    {
        return self::create([
            'UserID' => $username,
            'UserPwd' => md5($password),
            'Gender' => 'M',
            'Birthday' => now(),
            'NickName' => $username,
            'CountryCode' => 'EG',
            'AbusingCount' => 0,
        ]);
    }
}
