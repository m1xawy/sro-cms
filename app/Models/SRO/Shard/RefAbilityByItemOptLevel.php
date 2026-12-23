<?php

namespace App\Models\SRO\Shard;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class RefAbilityByItemOptLevel extends Model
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
    protected $table = 'dbo._RefAbilityByItemOptLevel';

    /**
     * The table primary Key.
     *
     * @var string
     */
    protected $primaryKey = 'ID';

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = ['*'];

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Ability link IDs keyed by RefItemID and ItemOptLevel.
     *
     * @return array<int, array<int, int>>
     */
    public static function getItemAbilities(): array
    {
        return Cache::remember('ref_ability_by_item_opt_level', config('global.cache.character_info', 86400), static function () {
            $abilities = [];

            foreach (self::orderBy('RefItemID')->orderBy('ItemOptLevel')->get(['ID', 'RefItemID', 'ItemOptLevel']) as $ability) {
                $abilities[(int) $ability->RefItemID][(int) $ability->ItemOptLevel] = (int) $ability->ID;
            }

            return $abilities;
        });
    }
}
