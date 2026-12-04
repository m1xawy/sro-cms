<?php

namespace App\Models\SRO\Shard;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Schedule extends Model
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
    protected $table = 'dbo._Schedule';

    /**
     * The table primary Key
     *
     * @var string
     */
    protected $primaryKey = 'ScheduleIdx';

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
     * Schedules matching the given definition IDs, cached by the ID set.
     *
     * @param  array<int, int|string>  $Idx
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getSchedules($Idx = [])
    {
        if (empty($Idx)) {
            return collect();
        }

        return Cache::remember('event_schedule_'.md5(implode(',', $Idx)), config('global.cache.event_schedule', 604800), function () use ($Idx) {
            return self::whereIn('ScheduleDefineIdx', $Idx)->get();
        });
    }
}
