<?php

namespace App\Models\SRO\Account;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class ItemNameDesc extends Model
{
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
    // protected $table = 'dbo._Rigid_ItemNameDesc';

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = ['*'];

    /**
     * Resolve the name table for the active server version.
     *
     * @return string
     */
    public function getTable()
    {
        if (config('global.server.version') === 'vSRO') {
            return 'dbo._ItemNameDesc';
        }

        return 'dbo._Rigid_ItemNameDesc';
    }

    /**
     * Resolve a single item name by its string ID.
     *
     * @param  string  $CodeName128
     * @return string The translated name, or the original ID when not found.
     */
    public static function getItemName($CodeName128): string
    {
        $version = config('global.server.version', 'iSRO');

        return Cache::remember("character_info_ItemNameDesc_{$version}_{$CodeName128}", config('global.cache.character_info', 86400), static function () use ($CodeName128) {
            if (config('global.server.version') === 'vSRO') {
                return self::where('NameStrID', $CodeName128)->value('RealName') ?: $CodeName128;
            }

            return self::where('StrID', $CodeName128)->value('ENG') ?: $CodeName128;
        });
    }

    /**
     * Resolve many item names in one query, keyed by string ID.
     *
     * @param  array<int, string>  $ids
     * @return array<string, string> Only IDs that exist in the name table.
     */
    public static function getItemNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        sort($ids, SORT_STRING);

        if (empty($ids)) {
            return [];
        }

        return cache()->remember('item_names_'.config('global.server.version', 'iSRO').':'.md5(json_encode($ids)), config('global.cache.character_info', 86400), function () use ($ids) {
            if (config('global.server.version') === 'vSRO') {
                return self::whereIn('NameStrID', $ids)->pluck('RealName', 'NameStrID')->toArray();
            }

            return self::whereIn('StrID', $ids)->pluck('ENG', 'StrID')->toArray();
        });
    }
}
