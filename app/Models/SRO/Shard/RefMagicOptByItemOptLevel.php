<?php

namespace App\Models\SRO\Shard;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class RefMagicOptByItemOptLevel extends Model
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
    protected $table = 'dbo._RefMagicOptByItemOptLevel';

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
     * Magic option rows grouped by ability link ID.
     *
     * @return array<int, array<int, static>>
     */
    public static function getOptionsByLink(): array
    {
        return Cache::remember('ref_magic_opt_by_item_opt_level', config('global.cache.character_info', 86400), static function () {
            $options = [];

            foreach (self::orderBy('Link')->orderBy('RefMagicOptID')->get(['Link', 'RefMagicOptID', 'MagicOptValue', 'TooltipType']) as $option) {
                $options[(int) $option->Link][] = $option;
            }

            return $options;
        });
    }
}
