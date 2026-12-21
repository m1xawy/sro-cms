<?php

namespace App\Models\SRO\Shard;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class RefMagicOpt extends Model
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
    protected $table = 'dbo._RefMagicOpt';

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
     * Magic options keyed by ID and by MOptName128 + MLevel.
     *
     * @return array{ID: array<int, static>, MOptName128: array<string, array<int, static>>}
     */
    public static function getMagicOptions(): array
    {
        static $options = null;

        if ($options === null) {
            $options = Cache::remember('magic_options', config('global.cache.character_info', 86400), static function () {
                $options = ['ID' => [], 'MOptName128' => []];

                foreach (self::orderBy('ID')->get() as $option) {
                    $options['ID'][(int) $option->ID] = $option;
                    $options['MOptName128'][$option->MOptName128][(int) $option->MLevel] ??= $option;
                }

                return $options;
            });
        }

        return $options;
    }
}
