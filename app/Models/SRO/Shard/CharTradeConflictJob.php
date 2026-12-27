<?php

namespace App\Models\SRO\Shard;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CharTradeConflictJob extends Model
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
    protected $table = 'dbo._CharTradeConflictJob';

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The character that owns this trade conflict job row.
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
     * iSRO job ranking ordered by reputation and job experience, optionally filtered by job type.
     *
     * @param  int  $limit
     * @param  int  $type  Job type filter; 0 returns every job.
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function getJobRanking($limit = 25, $type = 0)
    {
        return Cache::remember("ranking_job_isro_{$limit}_{$type}", config('global.cache.ranking_job', 3600), function () use ($type, $limit) {
            return self::select(
                '_Char.CharID',
                '_Char.CharName16',
                '_Char.NickName16',
                '_Char.RefObjID',
                '_UserTradeConflictJob.JobType',
                '_CharTradeConflictJob.JobLevel',
                '_CharTradeConflictJob.JobExp',
                '_CharTradeConflictJob.ReputationPoint',
                '_CharTradeConflictJob.KillCount',
                '_CharTradeConflictJob.Class',
                '_CharTradeConflictJob.Rank',
            )
                ->join('_Char', '_Char.CharID', '=', '_CharTradeConflictJob.CharID')
                ->join('_User', '_User.CharID', '=', '_Char.CharID')
                ->join('_UserTradeConflictJob', '_UserTradeConflictJob.UserJID', '=', '_User.UserJID')
                ->where('_Char.deleted', 0)
                ->where('_Char.CharID', '>', 0)
                ->where('_UserTradeConflictJob.JobType', '!=', 0)
                ->where('_Char.NickName16', '!=', '')
                ->whereNotNull('_Char.NickName16')
                ->when($type > 0, function ($query) use ($type) {
                    $query->where('_UserTradeConflictJob.JobType', '=', $type);
                })
                ->orderByDesc('_CharTradeConflictJob.ReputationPoint')
                ->orderByDesc('_CharTradeConflictJob.JobExp')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Character counts and percentages grouped by job type.
     *
     * @return array<string, array{count: int, percentage: float}>
     */
    public static function getJobTypeStats(): array
    {
        return Cache::remember('char_trade_conflict_job_type_stats', 600, function () {
            $counts = self::query()
                ->from(DB::raw('_Char WITH (NOLOCK)'))
                ->leftJoin(DB::raw('_User WITH (NOLOCK)'), '_User.CharID', '=', '_Char.CharID')
                ->leftJoin(DB::raw('_UserTradeConflictJob WITH (NOLOCK)'), '_UserTradeConflictJob.UserJID', '=', '_User.UserJID')
                ->where('_Char.deleted', 0)
                ->where('_Char.CharID', '>', 0)
                ->selectRaw('ISNULL(_UserTradeConflictJob.JobType, 0) AS JobType, COUNT(*) AS Total')
                ->groupBy(DB::raw('ISNULL(_UserTradeConflictJob.JobType, 0)'))
                ->get();

            $stats = [
                'trader' => 0,
                'hunter' => 0,
                'thief' => 0,
                'none' => 0,
            ];

            foreach ($counts as $row) {
                $type = match ((int) $row->JobType) {
                    1 => 'hunter',
                    2 => 'thief',
                    3 => 'trader',
                    default => 'none',
                };

                $stats[$type] += (int) $row->Total;
            }

            $total = array_sum($stats);

            return array_map(static fn (int $count) => [
                'count' => $count,
                'percentage' => $total > 0 ? round($count / $total * 100, 2) : 0.0,
            ], $stats);
        });
    }
}
