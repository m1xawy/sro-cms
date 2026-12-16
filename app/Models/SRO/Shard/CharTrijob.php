<?php

namespace App\Models\SRO\Shard;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class CharTrijob extends Model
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
    protected $table = 'dbo._CharTrijob';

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
     * The character that owns this trijob row.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function char()
    {
        return $this->belongsTo(Char::class, 'CharID', 'CharID');
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * vSRO job ranking ordered by job experience, optionally filtered by job type.
     *
     * @param  int  $limit
     * @param  int  $type  Job type filter; 0 returns every job.
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getJobRanking($limit = 25, $type = 0)
    {
        return Cache::remember("ranking_job_vsro_{$limit}_{$type}", config('global.cache.ranking_job', 3600), function () use ($type, $limit) {
            return self::select(
                '_Char.CharID',
                '_Char.CharName16',
                '_Char.NickName16',
                '_Char.RefObjID',
                '_CharTrijob.JobType',
                '_CharTrijob.Level',
                '_CharTrijob.Exp',
            )
                ->join('_Char', '_Char.CharID', '=', '_CharTrijob.CharID')
                ->join('_User', '_User.CharID', '=', '_Char.CharID')
                ->where('_Char.deleted', 0)
                ->where('_Char.CharID', '>', 0)
                ->where('_CharTrijob.JobType', '!=', 0)
                ->when($type > 0, function ($query) use ($type) {
                    $query->where('_CharTrijob.JobType', '=', $type);
                })
                ->orderByDesc('_CharTrijob.Exp')
                ->limit($limit)
                ->get();
        });
    }
}
