<?php

namespace App\Models\SRO\Account;

use App\Models\SRO\Portal\MuUser;
use App\Models\SRO\Shard\BuyCashItemListByWeb;
use App\Models\SRO\Shard\Char;
use App\Models\SRO\Shard\Chest;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TbUser extends Model
{
    use HasFactory;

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
    protected $table = 'dbo.TB_User';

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
    protected $fillable = [];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
    ];

    /**
     * The fillable attributes for vSRO.
     *
     * @var array<int, string>
     */
    protected array $fillable_vsro = [
        'StrUserID',
        'Name',
        'password',
        'Status',
        'GMrank',
        'Email',
        'regtime',
        'reg_ip',
        'sec_primary',
        'sec_content',
        'AccPlayTime',
        'LatestUpdateTime_ToPlayTime',
    ];

    /**
     * The fillable attributes for iSRO.
     *
     * @var array<int, string>
     */
    protected array $fillable_isro = [
        'PortalJID',
        'StrUserID',
        'ServiceCompany',
        'password',
        'Active',
        'UserIP',
        'CountryCode',
        'VisitDate',
        'RegDate',
        'sec_primary',
        'sec_content',
        'sec_grade',
        'AccPlayTime',
        'LatestUpdateTime_ToPlayTime',
    ];

    /**
     * Create a new model instance and apply the fillable list for the active server version.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        if (config('global.server.version') === 'vSRO') {
            $this->fillable = $this->fillable_vsro;
        } else {
            $this->fillable = $this->fillable_isro;
        }
    }

    /**
     * Register model events that keep the cached account count in sync.
     */
    protected static function booted()
    {
        static::created(fn () => Cache::forget('tb_user_count'));
        static::deleted(fn () => Cache::forget('tb_user_count'));
    }

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The currently active block (Type 1), with its punishment and latest end date.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function activeBlock()
    {
        return $this->hasOne(BlockedUser::class, 'UserJID', 'JID')
            ->where('Type', 1)
            ->where('timeEnd', '>', now())
            ->with('punishment')
            ->latest('timeEnd');
    }

    /**
     * The block record attached to the account, without filtering by expiry.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function blockedUser()
    {
        return $this->hasOne(BlockedUser::class, 'UserJID', 'JID');
    }

    /**
     * All punishments issued against the account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function punishments()
    {
        return $this->hasMany(Punishment::class, 'UserJID', 'JID');
    }

    /**
     * All web silk changes recorded for the account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function silkChanges()
    {
        return $this->hasMany(SkSilkChangeByWeb::class, 'JID', 'JID');
    }

    /**
     * All chest boxes belonging to the account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function chests()
    {
        return $this->hasMany(Chest::class, 'UserJID', 'JID');
    }

    /**
     * All web cash item entries belonging to the account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function buyCashItems()
    {
        return $this->hasMany(BuyCashItemListByWeb::class, 'JID', 'JID');
    }

    /**
     * All web item certify keys issued for the account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function certifyKey()
    {
        return $this->hasMany(WebItemCertifyKey::class, 'UserJID', 'JID');
    }

    /**
     * Silk purchase history stored for the account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function getSkSilkHistory()
    {
        return $this->hasMany(SkSilkBuyList::class, 'UserJID', 'JID');
    }

    /**
     * The iSRO portal user linked through PortalJID.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function muUser()
    {
        return $this->hasOne(MuUser::class, 'JID', 'PortalJID');
    }

    /**
     * The secondary password configured for the account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function secondaryPassword()
    {
        return $this->hasOne(SecondaryPassword::class, 'UserJID', 'JID');
    }

    /**
     * Characters owned by the account across the shard database.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function shardUser()
    {
        return $this->belongsToMany(Char::class, '_User', 'UserJID', 'CharID');
    }

    /**
     * The vSRO silk balance row for the account.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function SkSilk()
    {
        return $this->hasOne(SkSilk::class, 'JID', 'JID');
    }

    // ---------------------------------------------------------------------
    // Accessors
    // ---------------------------------------------------------------------

    /**
     * Cached silk balance, falling back to a zeroed row when none exists.
     *
     * @return \App\Models\SRO\Account\SkSilk
     */
    public function getGetSilkAttribute()
    {
        return Cache::remember("tb_user_silk_{$this->JID}", config('global.cache.account_info', 600), function () {
            return $this->SkSilk()->first() ?? new SkSilk([
                'JID' => $this->JID,
                'silk_own' => 0,
                'silk_gift' => 0,
                'silk_point' => 0,
            ]);
        });
    }

    /**
     * Cached list of characters owned by the account.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\SRO\Shard\Char>
     */
    public function getShardUserAttribute()
    {
        return Cache::remember("shard_user_{$this->JID}", config('global.cache.account_info', 600), function () {
            return $this->shardUser()->get() ?? collect();
        });
    }

    // ---------------------------------------------------------------------
    // Static write (create / update)
    // ---------------------------------------------------------------------

    /**
     * Create a vSRO game account from the registration data.
     *
     * @param  int|string  $jid  Unused; vSRO JID is an identity column.
     * @param  string  $username
     * @param  string  $password
     * @param  string  $email
     * @param  string  $ip
     * @return static
     */
    public static function setVSROAccount($jid, $username, $password, $email, $ip)
    {
        return self::create([
            'StrUserID' => strtolower($username),
            'Name' => $username,
            'password' => md5($password),
            'Status' => 1,
            'GMrank' => 0,
            'Email' => $email,
            'regtime' => now(),
            'reg_ip' => $ip,
            'sec_primary' => 3,
            'sec_content' => 3,
        ]);
    }

    /**
     * Create an iSRO game account from the registration data.
     *
     * @param  int|string  $jid
     * @param  string  $username
     * @param  string  $password
     * @param  string  $email  Unused; the iSRO TB_User table has no Email column.
     * @param  string  $ip
     * @return static
     */
    public static function setISROAccount($jid, $username, $password, $email, $ip)
    {
        return self::create([
            'PortalJID' => $jid,
            'StrUserID' => $username,
            'ServiceCompany' => 11,
            'password' => md5($password),
            'Active' => 1,
            'UserIP' => $ip,
            'CountryCode' => 'EG',
            'VisitDate' => now(),
            'RegDate' => now(),
            'sec_primary' => 3,
            'sec_content' => 3,
            'sec_grade' => 0,
            'AccPlayTime' => 0,
            'LatestUpdateTime_ToPlayTime' => 0,
        ]);
    }

    /**
     * Add or remove silk using the implementation for the active server version.
     *
     * @param  int|string  $jid  TB_User.JID for both server versions.
     * @param  int  $type
     * @param  int  $amount
     * @return void
     *
     * @throws \InvalidArgumentException When the JID is empty or the portal JID cannot be resolved on iSRO.
     */
    public static function updateSilk($jid, $type, $amount)
    {
        if (! $jid) {
            throw new \InvalidArgumentException('A TB user JID is required to update silk.');
        }

        if (config('global.server.version') === 'vSRO') {
            $type = in_array($type, [0, 1, 2]) ? $type : 0;
            SkSilk::updateSkSilk($jid, $type, $amount);

            return;
        }

        $type = in_array($type, [1, 3]) ? $type : 3;
        $tbUser = self::find($jid);
        $muUser = $tbUser?->muUser;

        if (! $muUser) {
            throw new \InvalidArgumentException('Unable to resolve portal account for JID '.$jid);
        }

        $newAmount = $muUser->updateChangedSilk($type, $amount);
        SkSilkChangeByWeb::setSilkChange($tbUser->JID, $newAmount, $amount, $type, 4);
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Total number of game accounts, cached for a short period.
     *
     * @return int
     */
    public static function getTbUserCount()
    {
        return Cache::remember('tb_user_count', 600, fn () => self::count());
    }

    // ---------------------------------------------------------------------
    // Instance actions
    // ---------------------------------------------------------------------

    /**
     * Update the email address stored in the game/portal account.
     */
    public function updateEmail(string $email): void
    {
        if (config('global.server.version') === 'vSRO') {
            DB::connection('account')->transaction(function () use ($email) {
                $this->update(['Email' => $email]);
            });

            Cache::forget("user_tbUser_{$this->JID}");

            return;
        }

        DB::connection('portal')->transaction(function () use ($email) {
            $this->muUser?->muEmail()->first()?->update(['EmailAddr' => $email]);

            $this->muUser?->muAlteredInfo()->first()?->update([
                'EmailAddr' => $email,
                'EmailReceptionStatus' => config('global.register_confirm') ? 'N' : 'Y',
                'EmailCertificationStatus' => config('global.register_confirm') ? 'N' : 'Y',
            ]);
        });

        if ($this->PortalJID) {
            Cache::forget("mu_user_email_{$this->PortalJID}");
        }

        Cache::forget("user_muUser_{$this->JID}");
        Cache::forget("user_tbUser_{$this->JID}");
    }

    /**
     * Update the password stored in the game/portal account.
     */
    public function updatePassword(string $password): void
    {
        $hash = md5($password);

        if (config('global.server.version') === 'vSRO') {
            DB::connection('account')->transaction(function () use ($hash) {
                $this->update(['password' => $hash]);
            });

            Cache::forget("user_tbUser_{$this->JID}");

            return;
        }

        DB::connection('portal')->transaction(function () use ($hash) {
            $this->muUser?->update(['UserPwd' => $hash]);
        });

        Cache::forget("user_muUser_{$this->JID}");

        DB::connection('account')->transaction(function () use ($hash) {
            $this->update(['password' => $hash]);
        });

        Cache::forget("user_tbUser_{$this->JID}");
    }

    /**
     * Suspend the account, creating or refreshing its punishment and block rows atomically.
     *
     * @return \App\Models\SRO\Account\Punishment
     */
    public function blockAccount(string $reason, int $durationHours, ?string $customReason = null)
    {
        return DB::connection('account')->transaction(function () use ($reason, $durationHours, $customReason) {
            $finalReason = $reason === 'Custom' ? ($customReason ?: $reason) : $reason;
            $punishment = Punishment::setPunishment($this->JID, $finalReason, now(), now()->copy()->addHours($durationHours));
            $blocked = BlockedUser::where('UserJID', $this->JID)
                ->where('Type', 1)
                ->where('timeEnd', '>', now())
                ->orderByDesc('timeEnd')
                ->first();

            if ($blocked) {
                $blocked->update([
                    'SerialNo' => $punishment->SerialNo,
                    'timeBegin' => now(),
                    'timeEnd' => now()->copy()->addHours($durationHours),
                ]);
            } else {
                BlockedUser::setBlockedUser($this->JID, $this->StrUserID, $punishment->SerialNo, now(), now()->copy()->addHours($durationHours));
            }

            return $punishment;
        });
    }

    /**
     * End the active block immediately.
     *
     * @return bool
     */
    public function unblockAccount()
    {
        return DB::connection('account')->transaction(function () {
            $serials = BlockedUser::where('UserJID', $this->JID)
                ->where('Type', 1)
                ->where('timeEnd', '>', now())
                ->pluck('SerialNo')
                ->filter()
                ->all();

            if (empty($serials)) {
                return false;
            }

            BlockedUser::whereIn('SerialNo', $serials)->update(['timeEnd' => now()]);
            Punishment::whereIn('SerialNo', $serials)->update(['Status' => 0]);

            return true;
        });
    }
}
