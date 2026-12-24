<?php

namespace App\Models\SRO\Shard;

use App\Models\SRO\Account\TbUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Chest extends Model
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
    protected $table = 'dbo._Chest';

    /**
     * The table primary Key
     *
     * @var string
     */
    protected $primaryKey = 'UserJID';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'UserJID',
        'Slot',
        'ItemID',
    ];

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The game account that owns this chest.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function tbUser()
    {
        return $this->belongsTo(TbUser::class, 'UserJID', 'JID');
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Chest items for an account within the given slot range, cached per account and range.
     *
     * @param  int|string  $UserJID
     * @param  int  $max
     * @param  int  $min
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getChest($UserJID, $max, $min)
    {
        return Cache::remember("character_info_chest_{$UserJID}_{$max}_{$min}", config('global.cache.character_info', 86400), static function () use ($UserJID, $max, $min) {
            return self::join('_Items', '_Items.ID64', '_Chest.ItemID')
                ->join('_RefObjCommon', '_Items.RefItemId', '_RefObjCommon.ID')
                ->join('_RefObjItem', '_RefObjCommon.Link', '_RefObjItem.ID')
                ->join('_User', '_Chest.UserJID', '=', '_User.UserJID')
                ->join('_Char', '_User.CharID', '=', '_Char.CharID')
                ->leftJoin('_BindingOptionWithItem', static function ($join) {
                    $join->on('_BindingOptionWithItem.nItemDBID', '_Items.ID64');
                    $join->where('_BindingOptionWithItem.bOptType', '=', '2');
                })
                ->where('_Chest.UserJID', '=', $UserJID)
                ->where('Slot', '<=', $max)
                ->where('Slot', '>=', $min)
                ->where('ItemID', '!=', 0)
                ->get();
        });
    }
}
