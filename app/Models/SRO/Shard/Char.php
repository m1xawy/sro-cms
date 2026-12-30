<?php

namespace App\Models\SRO\Shard;

use App\Models\SRO\Account\WebItemCertifyKey;
use App\Models\SRO\Guard\MaxiGuard\HwidList;
use App\Models\SRO\Guard\VanGuard\GameServerWebAppsKeys;
use App\Models\SRO\Guard\VPlus\OnlinePlayer;
use App\Models\SRO\Log\LogChatMessage;
use App\Models\SRO\Log\LogEventChar;
use App\Models\SRO\Log\LogEventItem;
use App\Models\SRO\Log\LogInstanceWorldInfo;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Char extends Model
{
    use HasFactory;

    /**
     * The Database connection name for the model.
     *
     * @var string
     */
    protected $connection = 'shard';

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
    protected $table = 'dbo._Char';

    /**
     * The table primary Key
     *
     * @var string
     */
    protected $primaryKey = 'CharID';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'CharID',
        'RefObjID',
        'CharName16',
        'NickName16',
        'LastLogout',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'LastLogout' => 'datetime',
    ];

    /**
     * The storage format of the model's date columns.
     *
     * @var string
     */
    protected $dateFormat = 'Y-m-d H:i:s';

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    /**
     * Clear cached character totals when a character is saved or deleted.
     */
    protected static function booted()
    {
        static::saved(function () {
            Cache::forget('char_count');
            Cache::forget('gold_sum');
        });
        static::deleted(function () {
            Cache::forget('char_count');
            Cache::forget('gold_sum');
        });
    }

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * Login and logout events for the character, newest first.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function getCharStatus()
    {
        return $this->hasMany(LogEventChar::class, 'CharID', 'CharID')
            ->whereIn('EventID', [4, 6])
            ->orderByDesc('EventTime');
    }

    /**
     * The guild membership row for the character.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function getGuildMemberUser()
    {
        return $this->hasOne(GuildMember::class, 'CharID', 'CharID');
    }

    /**
     * The guild the character belongs to, excluding the empty guild.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function getGuildUser()
    {
        return $this->hasOne(Guild::class, 'ID', 'GuildID')->where('ID', '!=', 0);
    }

    /**
     * The shard user record for the character.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function User()
    {
        return $this->belongsTo(User::class, 'CharID', 'CharID');
    }

    /**
     * The guild the character belongs to.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function guild()
    {
        return $this->belongsTo(Guild::class, 'GuildID', 'ID');
    }

    /**
     * The skill mastery rows belonging to the character.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function charSkillMasteries()
    {
        return $this->hasMany(CharSkillMastery::class, 'CharID', 'CharID');
    }

    /**
     * The iSRO trade conflict job row for the character.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function charTradeConflictJob()
    {
        return $this->hasOne(CharTradeConflictJob::class, 'CharID', 'CharID');
    }

    /**
     * The vSRO trijob row for the character.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function charTrijob()
    {
        return $this->hasOne(CharTrijob::class, 'CharID', 'CharID');
    }

    /**
     * The unique kill records for the character.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function charUniqueKills()
    {
        return $this->hasMany(CharUniqueKill::class, 'CharID', 'CharID');
    }

    /**
     * The pets owned by the character.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function charCos()
    {
        return $this->hasMany(CharCos::class, 'OwnerCharID', 'CharID');
    }

    /**
     * The timed jobs belonging to the character.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function timedJobs()
    {
        return $this->hasMany(TimedJob::class, 'CharID', 'CharID');
    }

    /**
     * All character event logs for the character.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function logEvents()
    {
        return $this->hasMany(LogEventChar::class, 'CharID', 'CharID');
    }

    /**
     * All item event logs for the character.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function logEventItems()
    {
        return $this->hasMany(LogEventItem::class, 'CharID', 'CharID');
    }

    /**
     * All instance world logs for the character.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function instanceWorldInfo()
    {
        return $this->hasMany(LogInstanceWorldInfo::class, 'CharID', 'CharID');
    }

    /**
     * All chat messages sent by the character.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function chatMessages()
    {
        return $this->hasMany(LogChatMessage::class, 'CharName', 'CharName16');
    }

    // ---------------------------------------------------------------------
    // Accessors
    // ---------------------------------------------------------------------

    /**
     * Sum of equipment points from the character's equipped items, cached per character.
     *
     * @return int|string|null
     */
    public function getItemPointAttribute()
    {
        return cache()->remember("char_item_points_{$this->CharID}", config('global.cache.character_info', 86400), function () {
            return DB::connection($this->getConnectionName())
                ->table(DB::raw('_Inventory AS inv WITH (NOLOCK)'))
                ->join(DB::raw('_Items AS i WITH (NOLOCK)'), 'i.ID64', '=', 'inv.ItemID')
                ->join(DB::raw('_RefObjCommon AS r WITH (NOLOCK)'), 'r.ID', '=', 'i.RefItemID')
                ->leftJoin(DB::raw('_BindingOptionWithItem AS b WITH (NOLOCK)'), function ($join) {
                    $join->on('b.nItemDBID', '=', 'i.ID64')
                        ->where('b.bOptType', 2)
                        ->where('b.nOptValue', '>', 0);
                })
                ->where('inv.CharID', $this->CharID)
                ->where('inv.Slot', '<', 13)
                ->whereNotIn('inv.Slot', [7, 8])
                ->where('inv.ItemID', '>', 0)
                ->selectRaw("
                      SUM(ISNULL(b.nOptValue,0))
                    + SUM(ISNULL(i.OptLevel,0))
                    + SUM(ISNULL(r.ReqLevel1,0))
                    + SUM(CASE WHEN r.CodeName128 LIKE '%_A_RARE%' THEN 5 ELSE 0 END)
                    + SUM(CASE WHEN r.CodeName128 LIKE '%_B_RARE%' THEN 10 ELSE 0 END)
                    + SUM(CASE WHEN r.CodeName128 LIKE '%_C_RARE%' THEN 15 ELSE 0 END)
                    AS ItemPoints
                ")
                ->value('ItemPoints');
        });
    }

    /**
     * Honor points earned in the training camp, cached per character.
     *
     * @return int
     */
    public function getHonorPointAttribute()
    {
        return cache()->remember("char_honor_points_{$this->CharID}", config('global.cache.character_info', 86400), function () {
            return (int) (DB::connection($this->getConnectionName())
                ->table(DB::raw('_TrainingCampMember AS tcm WITH (NOLOCK)'))
                ->where('tcm.CharID', $this->CharID)
                ->value('tcm.HonorPoint') ?? 0);
        });
    }

    /**
     * Unique kill points earned by the character, cached per character.
     *
     * @return int
     */
    public function getUniquePointAttribute()
    {
        return LogInstanceWorldInfo::getCharUniquePoint($this->CharID);
    }

    /**
     * iSRO job type and level for the character, cached per character.
     *
     * @return object|null
     */
    public function getCharJobISRO()
    {
        return cache()->remember("char_job_isro_{$this->CharID}", config('global.cache.character_info', 86400), function () {
            return DB::connection($this->getConnectionName())
                ->table(DB::raw('_User as u WITH (NOLOCK)'))
                ->join(DB::raw('_UserTradeConflictJob as j WITH (NOLOCK)'), 'j.UserJID', '=', 'u.UserJID')
                ->leftJoin(DB::raw('_CharTradeConflictJob as c WITH (NOLOCK)'), 'c.CharID', '=', 'u.CharID')
                ->where('u.CharID', $this->CharID)
                ->select(
                    'j.JobType',
                    DB::raw('ISNULL(c.JobLevel, 0) as JobLevel')
                )
                ->first();
        });
    }

    /**
     * vSRO job type and level for the character, cached per character.
     *
     * @return object|null
     */
    public function getCharJobVSRO()
    {
        return cache()->remember("char_job_vsro_{$this->CharID}", config('global.cache.character_info', 86400), function () {
            return DB::connection($this->getConnectionName())
                ->table(DB::raw('_CharTrijob WITH (NOLOCK)'))
                ->where('CharID', $this->CharID)
                ->select('JobType', 'Level')
                ->first();
        });
    }

    /**
     * Job type and level using the column layout of the configured server version.
     *
     * @return object|null
     */
    public function getCharJobAttribute()
    {
        if (config('global.server.version') === 'vSRO') {
            return $this->getCharJobVSRO();
        }

        return $this->getCharJobISRO();
    }

    /**
     * Whether the last login event for the character is a login, cached for ten minutes.
     */
    public function getIsOnlineAttribute(): bool
    {
        return Cache::remember("char_online_{$this->CharID}", 600, function () {
            return optional($this->getCharStatus()->first())->EventID == 4;
        });
    }

    /**
     * Whether the last login event for the character is a logout, cached for ten minutes.
     */
    public function getIsOfflineAttribute(): bool
    {
        return Cache::remember("char_offline_{$this->CharID}", 600, function () {
            return optional($this->getCharStatus()->first())->EventID == 6;
        });
    }

    /**
     * Inventory set for the character within the given slot range.
     *
     * @param  int  $max  Highest slot to include.
     * @param  int  $min  Lowest slot to include.
     * @param  int  $not  Slot to exclude.
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function getCharInventorySet(int $max = 12, int $min = 0, int $not = 8)
    {
        return app(InventoryService::class)->getInventorySet($this->CharID, $max, $min, $not);
    }

    /**
     * Avatar inventory set for the character.
     *
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function getCharInventoryAvatarAttribute()
    {
        return app(InventoryService::class)->getInventoryAvatar($this->CharID);
    }

    /**
     * Job equipment set for the character, empty on vSRO.
     *
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function getCharInventoryJobAttribute()
    {
        if (config('global.server.version') === 'vSRO') {
            return collect();
        }

        return app(InventoryService::class)->getInventoryJob($this->CharID);
    }

    /**
     * Storage items for the account owning the character.
     *
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function getCharStorageItemsAttribute()
    {
        return app(InventoryService::class)->getStorageItems($this->user?->UserJID ?? 0, 180, 0);
    }

    /**
     * Web chest items for the account owning the character.
     *
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public function getCharChestItemsAttribute()
    {
        return BuyCashItemListByWeb::getWebChest($this->user?->UserJID ?? 0);
    }

    /**
     * Items stored in the character's pet inventory.
     *
     * @param  int|null  $petId  Pet to read; null uses the character's default pet.
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function getCharPetItems(?int $petId = null)
    {
        return app(InventoryService::class)->getPetItems($this->CharID, $petId, 196, 0);
    }

    /**
     * Unique kill history for the character.
     *
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function getUniqueHistoryAttribute()
    {
        return LogInstanceWorldInfo::getCharAdvancedUniqueKill($this->CharID) ?? collect();
    }

    /**
     * Recent global chat messages sent by the character.
     *
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function getGlobalHistoryAttribute()
    {
        return LogChatMessage::getGlobalChat($this->CharName16, 5) ?? collect();
    }

    /**
     * PvP kill/death statistics for the character.
     *
     * @return object
     */
    public function getPvpKDAttribute()
    {
        return LogEventChar::getCharKD($this->CharID, 'pvp');
    }

    /**
     * Job kill/death statistics for the character.
     *
     * @return object
     */
    public function getJobKDAttribute()
    {
        return LogEventChar::getCharKD($this->CharID, 'job');
    }

    /**
     * Latest PvP kills for the character.
     *
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function getPvpKillAttribute()
    {
        return LogEventChar::getPvpKill($this->CharID, 5);
    }

    /**
     * Latest job kills for the character.
     *
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function getJobKillAttribute()
    {
        return LogEventChar::getJobKill($this->CharID, 5);
    }

    /**
     * Guild of the character, cached for one day.
     *
     * @return \App\Models\SRO\Shard\Guild|null
     */
    public function getGuildAttribute()
    {
        return cache()->remember("char_guild_{$this->CharID}", 86400, fn () => $this->guild()->first());
    }

    /**
     * Whether the character has an item equipped in the job suit slot.
     */
    public function getHasJobSuitAttribute(): bool
    {
        return (bool) Inventory::getInventorySlot($this->CharID, 8);
    }

    /**
     * Names of the pets owned by the character.
     *
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function getCharPetsAttribute()
    {
        return InvCOS::getPetNames($this->CharID);
    }

    /**
     * Skill build information for the character.
     *
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function getBuildInfoAttribute()
    {
        return CharSkillMastery::getCharBuildInfo($this->CharID);
    }

    /**
     * Active buff information for the character.
     *
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function getBuffInfoAttribute()
    {
        return TimedJob::getCharBuffInfo($this->CharID);
    }

    /**
     * Get the base 3D model path for the character.
     * Returns the AssocFileObj128 from RefObjCommon table.
     */
    public function getCharModelAttribute()
    {
        return cache()->remember("char_3d_model_{$this->RefObjID}", config('global.cache.character_info', 86400), function () {
            return RefObjCommon::where('ID', $this->RefObjID)->value('AssocFileObj128');
        });
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Player ranking ordered by equipment points and level, optionally filtered.
     *
     * @param  int  $limit
     * @param  int  $CharID
     * @param  string  $CharName
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getPlayerRanking($limit = 25, $CharID = 0, $CharName = '')
    {
        return Cache::remember("ranking_player_fast_{$limit}_{$CharID}_{$CharName}", config('global.cache.ranking_player', 3600), function () use ($limit, $CharID, $CharName) {
            $query = self::from(DB::raw('_Char WITH (NOLOCK)'))
                ->select(
                    '_Char.CharID',
                    '_Char.CharName16',
                    '_Char.CurLevel',
                    '_Char.RefObjID',
                    '_Char.NickName16',
                    '_Char.HwanLevel',
                    '_Char.HP',
                    '_Char.MP',
                    '_Char.Strength',
                    '_Char.Intellect',
                    '_Guild.ID',
                    '_Guild.Name',

                    DB::raw("(
                        SELECT
                              SUM(ISNULL(b.nOptValue,0))
                            + SUM(ISNULL(i.OptLevel,0))
                            + SUM(ISNULL(r.ReqLevel1,0))
                            + SUM(CASE WHEN r.CodeName128 LIKE '%_A_RARE%' THEN 5 ELSE 0 END)
                            + SUM(CASE WHEN r.CodeName128 LIKE '%_B_RARE%' THEN 10 ELSE 0 END)
                            + SUM(CASE WHEN r.CodeName128 LIKE '%_C_RARE%' THEN 15 ELSE 0 END)
                        FROM _Inventory inv WITH (NOLOCK)
                        JOIN _Items i WITH (NOLOCK) ON i.ID64 = inv.ItemID
                        JOIN _RefObjCommon r WITH (NOLOCK) ON r.ID = i.RefItemID
                        LEFT JOIN _BindingOptionWithItem b WITH (NOLOCK)
                            ON b.nItemDBID = i.ID64
                           AND b.bOptType = 2
                           AND b.nOptValue > 0
                        WHERE inv.CharID = _Char.CharID
                          AND inv.Slot < 13
                          AND inv.Slot NOT IN (7,8)
                          AND inv.ItemID > 0
                    ) AS ItemPoints")
                );

            if (config('global.server.version') === 'vSRO') {
                $query->addSelect('_CharTrijob.JobType', '_CharTrijob.Level')
                    ->leftJoin(DB::raw('_CharTrijob WITH (NOLOCK)'), '_Char.CharID', '=', '_CharTrijob.CharID');
            } else {
                $query->addSelect('_UserTradeConflictJob.JobType', '_CharTradeConflictJob.JobLevel')
                    ->join(DB::raw('_User WITH (NOLOCK)'), '_User.CharID', '=', '_Char.CharID')
                    ->join(DB::raw('_UserTradeConflictJob WITH (NOLOCK)'), '_UserTradeConflictJob.UserJID', '=', '_User.UserJID')
                    ->leftJoin(DB::raw('_CharTradeConflictJob WITH (NOLOCK)'), '_CharTradeConflictJob.CharID', '=', '_Char.CharID');
            }

            $query->leftJoin(DB::raw('_Guild WITH (NOLOCK)'), '_Char.GuildID', '=', '_Guild.ID')
                ->where('_Char.deleted', 0)
                ->when($CharID > 0, fn ($q) => $q->where('_Char.CharID', $CharID))
                ->when($CharName, fn ($q) => $q->where('_Char.CharName16', 'like', "%{$CharName}%"))
                ->whereNotIn('_Char.CharName16', config('ranking.hidden.characters'))
                ->orderByDesc('ItemPoints')
                ->orderByRaw('_Char.CurLevel DESC OPTION (LOOP JOIN, MAX_GRANT_PERCENT = 5)')
                ->limit($limit);

            return $query->get();
        });
    }

    /**
     * Level ranking ordered by level and experience, cached by limit.
     *
     * @param  int  $limit
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getLevelRanking($limit = 25)
    {
        return Cache::remember("ranking_level_{$limit}", config('global.cache.ranking_player', 3600), function () use ($limit) {
            return self::from(DB::raw('_Char WITH (NOLOCK)'))
                ->select(
                    '_Char.CharID',
                    '_Char.CharName16',
                    '_Char.CurLevel',
                    '_Char.RefObjID',
                    '_Char.ExpOffset',
                    '_Guild.ID',
                    '_Guild.Name',
                )
                ->leftJoin(DB::raw('_Guild WITH (NOLOCK)'), '_Char.GuildID', '=', '_Guild.ID')
                ->where('_Char.deleted', 0)
                ->whereNotIn('_Char.CharName16', config('ranking.hidden.characters'))
                ->orderByDesc('_Char.CurLevel')
                ->orderByDesc('_Char.ExpOffset')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Find a character by exact name, cached by name.
     *
     * @param  string  $name
     * @return static
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public static function getCharByName($name)
    {
        return Cache::remember("char_name_{$name}", config('global.cache.character_info', 86400), function () use ($name) {
            return self::where('CharName16', $name)->firstOrFail();
        });
    }

    /**
     * Position and region of every character.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getCharLocations()
    {
        return self::select('CharID', 'CharName16', 'PosX', 'PosZ', 'PosY', 'LatestRegion')->get();
    }

    /**
     * Total number of characters, cached for ten minutes.
     *
     * @return int
     */
    public static function getCharCount()
    {
        return Cache::remember('char_count', 600, fn () => self::count());
    }

    /**
     * Sum of all character gold, cached for ten minutes.
     *
     * @return int|string|null
     */
    public static function getGoldSum()
    {
        return Cache::remember('gold_sum', 600, fn () => self::query()->sum('RemainGold'));
    }

    /**
     * Character counts and percentages grouped by race.
     *
     * @return array<string, array{count: int, percentage: float}>
     */
    public static function getRaceGenderStats(): array
    {
        return Cache::remember('char_race_gender_stats', 600, function () {
            $counts = self::query()
                ->where('deleted', 0)
                ->where('CharID', '>', 0)
                ->selectRaw("
                    SUM(CASE WHEN RefObjID > 2000 THEN 1 ELSE 0 END) AS europe,
                    SUM(CASE WHEN RefObjID <= 2000 THEN 1 ELSE 0 END) AS chinese,
                    SUM(CASE WHEN RefObjID BETWEEN 1907 AND 1919
                        OR RefObjID BETWEEN 14717 AND 14729
                        OR RefObjID BETWEEN 14875 AND 14887 THEN 1 ELSE 0 END) AS male,
                    SUM(CASE WHEN RefObjID BETWEEN 1920 AND 1932
                        OR RefObjID BETWEEN 14730 AND 14742
                        OR RefObjID BETWEEN 14888 AND 14900 THEN 1 ELSE 0 END) AS female
                ")
                ->first();

            $europe = (int) ($counts->europe ?? 0);
            $chinese = (int) ($counts->chinese ?? 0);
            $male = (int) ($counts->male ?? 0);
            $female = (int) ($counts->female ?? 0);

            $total = $europe + $chinese;
            $genderTotal = $male + $female;

            return [
                'chinese' => [
                    'count' => $chinese,
                    'percentage' => $total > 0 ? round($chinese / $total * 100, 2) : 0.0,
                ],
                'europe' => [
                    'count' => $europe,
                    'percentage' => $total > 0 ? round($europe / $total * 100, 2) : 0.0,
                ],
                'male' => [
                    'count' => $male,
                    'percentage' => $genderTotal > 0 ? round($male / $genderTotal * 100, 2) : 0.0,
                ],
                'female' => [
                    'count' => $female,
                    'percentage' => $genderTotal > 0 ? round($female / $genderTotal * 100, 2) : 0.0,
                ],
            ];
        });
    }

    /**
     * Resolve the character name from the request using the active guard system.
     */
    public static function resolveCharname(Request $request): ?string
    {
        $guardSystem = strtolower(config('global.server.guard', 'isro'));

        switch ($guardSystem) {
            case 'maxiguard':
                $token = $request->query('webtoken');

                return $token ? HwidList::resolveCharnameFromToken($token) : null;

            case 'vplus':
                $token = $request->header('X-Session-Token');

                return $token ? OnlinePlayer::resolveCharnameFromToken($token) : null;

            case 'vanguard':
                $key = $request->query('key');

                return $key ? GameServerWebAppsKeys::resolveCharnameFromKey($key) : null;

            case 'none':
                $charname = $request->query('charname');
                if (empty($charname)) {
                    return null;
                }

                // Verify the character actually exists in the _Char table
                return self::where('CharName16', $charname)->exists() ? $charname : null;

            case 'isro':
            default:
                return WebItemCertifyKey::resolveCharname($request);
        }
    }

    // ---------------------------------------------------------------------
    // Instance actions
    // ---------------------------------------------------------------------

    /**
     * Move the character to the default spawn point.
     */
    public function setCharUnstuckPosition(): bool
    {
        return $this->forceFill([
            'LatestRegion' => 25000,
            'PosX' => 969,
            'PosY' => 0,
            'PosZ' => 1369,
            'AppointedTeleport' => 2094,
            'TelPosX' => 0,
            'TelPosY' => 0,
            'TelPosZ' => 0,
            'DiedPosX' => 0,
            'DiedPosY' => 0,
            'DiedPosZ' => 0,
            'WorldID' => 1,
            'TelWorldID' => 1,
            'DiedWorldID' => 1,
        ])->save();
    }

    /**
     * Add an item to the character through the shard stored procedure.
     *
     * @return string Human readable result message.
     */
    public function addItem(string $itemCode, int $quantity = 1, int $type = 1): string
    {
        $errorMessages = [
            1 => 'Success',
            -1 => 'Unknown item',
            -2 => 'Character does not exist',
            -3 => 'Inventory is full',
            -4 => 'Item ID is NULL',
            -5 => 'Item reference link is NULL',
            -6 => 'Not an item',
            -7 => 'Failed for unknown reason',
        ];

        try {
            $result = DB::connection($this->getConnectionName())->selectOne(
                'DECLARE @return_code int; EXEC @return_code = _ADD_ITEM_EXTERN @charname = ?, @codename = ?, @data = ?, @opt_level = ?, @variance = NULL; SELECT @return_code AS return_code;',
                [$this->CharName16, $itemCode, $quantity, $type]
            );

            $returnCode = (is_object($result) && property_exists($result, 'return_code')) ? (int) $result->return_code : -1;

            return $errorMessages[$returnCode] ?? 'Unknown error code: '.$returnCode;
        } catch (\Exception $e) {
            return $errorMessages[-7];
        }
    }

    /**
     * Deliver an item to the character using the active guard system.
     *
     * @throws \InvalidArgumentException
     */
    public function deliverItem(int $itemID, int $quantity): bool
    {
        $itemCode = RefObjCommon::find($itemID)?->codeName;
        if (! $itemCode) {
            throw new \InvalidArgumentException('Unknown item');
        }

        switch (strtolower(config('global.server.guard', 'isro'))) {
            case 'maxiguard':
                HwidList::addItemToChest($this->CharName16, $itemCode, $quantity);
                break;

            case 'vplus':
                OnlinePlayer::addItemToChest($this->CharID, $itemID, $quantity);
                break;

            case 'vanguard':
                GameServerWebAppsKeys::addItemViaShardManager($this->CharID, $itemID, $quantity);
                break;

            case 'none':
                $result = $this->addItem($itemCode, $quantity);
                if ($result !== 'Success') {
                    throw new \InvalidArgumentException($result);
                }
                break;

            case 'isro':
            default:
                BuyCashItemListByWeb::addItemToChest($this, $itemID, $quantity, $itemCode);
                break;
        }

        return true;
    }

    /**
     * Send an in-game notification using the active guard system.
     *
     * @throws \InvalidArgumentException
     */
    public function sendNotification(string $message, int $type = 1): bool
    {
        switch (strtolower(config('global.server.guard', 'isro'))) {
            case 'maxiguard':
                HwidList::sendCharacterNotification($this->CharName16, $message, $type);
                break;

            case 'vplus':
                OnlinePlayer::sendCharacterNotification($this->CharID, $message, $type);
                break;

            case 'vanguard':
                GameServerWebAppsKeys::sendCharacterNotification($this->CharID, $message, $type);
                break;

            case 'none':
            case 'isro':
            default:
                throw new \InvalidArgumentException('Notifications are not supported for the current guard system.');
        }

        return true;
    }
}
