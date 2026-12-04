<?php

namespace App\Models\SRO\Shard;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class SiegeFortress extends Model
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
    protected $table = 'dbo._SiegeFortress';

    /**
     * The table primary Key
     *
     * @var string
     */
    protected $primaryKey = 'FortressID';

    /**
     * The attributes that should be cast to native types.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'CreatedDungeonTime' => 'datetime',
    ];

    /**
     * The storage format of the model's date columns.
     *
     * @var string
     */
    protected $dateFormat = 'Y-m-d H:i:s';

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = ['*'];

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The guild currently occupying the fortress.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function getGuildName()
    {
        return $this->hasOne(Guild::class, 'ID', 'GuildID')->where('ID', '!=', 0);
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Fortress ownership rows joined with the occupying guild, cached for a week.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getFortressWar()
    {
        return Cache::remember('fortress_war', config('global.cache.fortress_war', 604800), function () {
            return self::select([
                'FortressID',
                'GuildID',
                'TaxRatio',
                '_Guild.Name',
            ])
                ->join('_Guild', '_SiegeFortress.GuildID', '=', '_Guild.ID')
                ->get();
        });
    }
}
