<?php

namespace App\Models\SRO\Shard;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class InventoryForAvatar extends Model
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
    protected $table = 'dbo._InventoryForAvatar';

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
        'Slot',
        'ItemID',
    ];

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The character that owns this avatar inventory row.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function getChar()
    {
        return $this->belongsTo(Char::class, 'CharID');
    }

    /**
     * The item stored in this avatar inventory row.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function getItem()
    {
        return $this->belongsTo(Items::class, 'ItemID', 'ID64');
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Avatar inventory rows for a character, cached per character.
     *
     * @param  int|string  $CharID
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getInventoryForAvatar($CharID)
    {
        return Cache::remember("character_info_inventory_avatar_{$CharID}", config('global.cache.character_info', 86400), static function () use ($CharID) {
            return self::join('_Items', '_Items.ID64', '_InventoryForAvatar.ItemID')
                ->join('_RefObjCommon', '_Items.RefItemId', '_RefObjCommon.ID')
                ->join('_RefObjItem', '_RefObjCommon.Link', '_RefObjItem.ID')
                ->where('CharID', '=', $CharID)
                ->where('Slot', '<=', 5)
                ->where('Slot', '>=', 0)
                ->where('ItemID', '!=', 0)
                ->get();
        });
    }
}
