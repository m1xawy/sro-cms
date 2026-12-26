<?php

namespace App\Models\SRO\Shard;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class GuildChest extends Model
{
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
    protected $table = 'dbo._GuildChest';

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
    protected $fillable = [
        'GuildID',
        'Slot',
        'ItemID',
    ];

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Guild chest items within the given slot range, cached per guild and range.
     *
     * @param  int|string  $GuildID
     * @param  int  $max
     * @param  int  $min
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getGuildChest($GuildID, $max = 210, $min = 0)
    {
        return Cache::remember("guild_info_chest_{$GuildID}_{$max}_{$min}", config('global.cache.guild_info', 86400), static function () use ($GuildID, $max, $min) {
            return self::join('_Items', '_Items.ID64', '_GuildChest.ItemID')
                ->join('_RefObjCommon', '_Items.RefItemId', '_RefObjCommon.ID')
                ->join('_RefObjItem', '_RefObjCommon.Link', '_RefObjItem.ID')
                ->leftJoin('_BindingOptionWithItem', static function ($join) {
                    $join->on('_BindingOptionWithItem.nItemDBID', '_Items.ID64');
                    $join->where('_BindingOptionWithItem.bOptType', '=', '2');
                })
                ->where('_GuildChest.GuildID', '=', $GuildID)
                ->where('_GuildChest.Slot', '<=', $max)
                ->where('_GuildChest.Slot', '>=', $min)
                ->where('_GuildChest.ItemID', '!=', 0)
                ->get();
        });
    }
}
