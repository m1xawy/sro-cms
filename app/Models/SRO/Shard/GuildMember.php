<?php

namespace App\Models\SRO\Shard;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class GuildMember extends Model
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
    protected $table = 'dbo._GuildMember';

    /**
     * The table primary Key
     *
     * @var string
     */
    protected $primaryKey = 'GuildID';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'JoinDate' => 'datetime',
    ];

    /**
     * The storage format of the model's date columns.
     *
     * @var string
     */
    protected $dateFormat = 'Y-m-d H:i:s';

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The character that owns this guild membership row.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function char()
    {
        return $this->belongsTo(Char::class, 'CharID', 'CharID');
    }

    /**
     * The guild this membership row belongs to.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function guild()
    {
        return $this->belongsTo(Guild::class, 'GuildID', 'ID');
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Fortress war player ranking ordered by kills, cached by limit.
     *
     * @param  int  $limit
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getFortressPlayerRanking($limit = 25)
    {
        return Cache::remember("ranking_fortress_player_{$limit}", config('global.cache.ranking_fortress_player', 3600), function () use ($limit) {
            return self::select(
                '_Char.CharID',
                '_Char.CharName16',
                '_Char.RefObjID',
                '_GuildMember.GuildWarKill',
                '_GuildMember.GuildWarKilled'
            )
                ->join('_Char', '_Char.CharID', '=', '_GuildMember.CharID')
                ->where('_Char.deleted', '=', 0)
                ->where('_Char.CharID', '>', 0)
                ->groupBy(
                    '_Char.CharID',
                    '_Char.CharName16',
                    '_Char.RefObjID',
                    '_GuildMember.GuildWarKill',
                    '_GuildMember.GuildWarKilled',
                )
                ->orderByDesc('_GuildMember.GuildWarKill')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Guild members ordered by rank, contribution and war performance, cached per guild.
     *
     * @param  int|string  $GuildID
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getGuildInfoMembers($GuildID)
    {
        return Cache::remember("guild_info_members_{$GuildID}", config('global.cache.guild_info', 86400), function () use ($GuildID) {
            return self::where('GuildID', $GuildID)
                ->orderBy('MemberClass', 'asc')
                ->orderBy('Contribution', 'desc')
                ->orderBy('GuildWarKill', 'desc')
                ->orderBy('CharLevel', 'desc')
                ->orderBy('GP_Donation', 'desc')
                ->get();
        });
    }
}
