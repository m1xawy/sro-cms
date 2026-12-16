<?php

namespace App\Models\SRO\Log;

use App\Models\SRO\Shard\Char;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LogEventChar extends Model
{
    use HasFactory;

    /**
     * The Database connection name for the model.
     *
     * @var string
     */
    protected $connection = 'log';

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
    protected $table = 'dbo._LogEventChar';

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
     * The character this event log entry belongs to.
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
     * Latest PvP kills for history pages / widgets.
     *
     * @param  int|null  $charID  Optional killer character ID filter.
     * @param  int|null  $limit
     */
    public static function getPvpKill($charID = null, $limit = 25)
    {
        return Cache::remember('pvp_kill_logs_'.($charID ?? 'all').'_'.($limit ?? 'all'), 3600, function () use ($limit, $charID) {
            return DB::connection('log')
                ->table(DB::raw("(
                    SELECT
                        lec.EventTime,
                        lec.CharID AS DeadCharID,
                        CASE
                            WHEN CHARINDEX('(', lec.strDesc) > 0 AND CHARINDEX(')', lec.strDesc) > CHARINDEX('(', lec.strDesc)
                                THEN SUBSTRING(
                                    lec.strDesc,
                                    CHARINDEX('(', lec.strDesc) + 1,
                                    CHARINDEX(')', lec.strDesc) - CHARINDEX('(', lec.strDesc) - 1
                                ) COLLATE Korean_Wansung_CI_AS
                            ELSE NULL
                        END AS KillerCharName
                    FROM ".DB::connection('log')->getDatabaseName().".dbo._LogEventChar lec
                    WHERE lec.EventID = 20
                        AND CHARINDEX('My: no job, Neutral,', lec.strDesc) > 0
                        AND CHARINDEX('): no job, Neutral, ', lec.strDesc) > 0
                ) AS LogEventChar"))
                ->leftJoin(
                    DB::raw(DB::connection('shard')->getDatabaseName().'.[dbo].[_Char] AS k'),
                    'k.CharName16',
                    '=',
                    'LogEventChar.KillerCharName'
                )
                ->leftJoin(
                    DB::raw(DB::connection('shard')->getDatabaseName().'.[dbo].[_Char] AS c'),
                    'c.CharID',
                    '=',
                    'LogEventChar.DeadCharID'
                )
                ->select([
                    'LogEventChar.EventTime',
                    'k.CharID',
                    DB::raw('COALESCE(k.CharName16, LogEventChar.KillerCharName) AS CharName16'),
                    'k.RefObjID',
                    'k.CurLevel',
                    'c.CharName16 AS DeadCharName16',
                    'LogEventChar.DeadCharID AS DeadCharID',
                    'c.RefObjID AS DeadRefObjID',
                    'c.CurLevel AS DeadCurLevel',
                ])
                ->when($charID !== null, function ($query) use ($charID) {
                    $query->where('k.CharID', $charID);
                })
                ->orderBy('LogEventChar.EventTime', 'desc')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Latest job kills for history pages / widgets.
     *
     * @param  int|null  $charID  Optional killer character ID filter.
     * @param  int|null  $limit
     */
    public static function getJobKill($charID = null, $limit = 25)
    {
        return Cache::remember('job_kill_logs_'.($charID ?? 'all').'_'.($limit ?? 'all'), 3600, function () use ($limit, $charID) {
            return DB::connection('log')
                ->table(DB::raw("(
                    SELECT
                        lec.EventTime,
                        lec.CharID AS DeadCharID,
                        CASE
                            WHEN CHARINDEX('(', lec.strDesc) > 0 AND CHARINDEX(')', lec.strDesc) > CHARINDEX('(', lec.strDesc)
                                THEN SUBSTRING(
                                    lec.strDesc,
                                    CHARINDEX('(', lec.strDesc) + 1,
                                    CHARINDEX(')', lec.strDesc) - CHARINDEX('(', lec.strDesc) - 1
                                ) COLLATE Korean_Wansung_CI_AS
                            ELSE NULL
                        END AS KillerCharName
                    FROM ".DB::connection('log')->getDatabaseName().".dbo._LogEventChar lec
                    WHERE lec.EventID = 20
                        AND CHARINDEX(', Neutral, no freebattle team', lec.strDesc) > 0
                        AND CHARINDEX(', Neutral, no freebattle team', lec.strDesc, CHARINDEX(', Neutral, no freebattle team', lec.strDesc) + 1) > 0
                ) AS LogEventChar"))
                ->leftJoin(
                    DB::raw(DB::connection('shard')->getDatabaseName().'.[dbo].[_Char] AS k'),
                    'k.CharName16',
                    '=',
                    'LogEventChar.KillerCharName'
                )
                ->leftJoin(
                    DB::raw(DB::connection('shard')->getDatabaseName().'.[dbo].[_Char] AS c'),
                    'c.CharID',
                    '=',
                    'LogEventChar.DeadCharID'
                )
                ->select([
                    'LogEventChar.EventTime',
                    'k.CharID',
                    DB::raw('COALESCE(k.CharName16, LogEventChar.KillerCharName) AS CharName16'),
                    'k.RefObjID',
                    'k.CurLevel',
                    'c.CharName16 AS DeadCharName16',
                    'LogEventChar.DeadCharID AS DeadCharID',
                    'c.RefObjID AS DeadRefObjID',
                    'c.CurLevel AS DeadCurLevel',
                ])
                ->when($charID !== null, function ($query) use ($charID) {
                    $query->where('k.CharID', $charID);
                })
                ->orderBy('LogEventChar.EventTime', 'desc')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * PvP or job kill/death counters (K/D) for a character.
     *
     * @param  int  $charID
     * @param  string  $type  Either "pvp" or "job".
     * @return object
     */
    public static function getCharKD($charID, string $type = 'pvp')
    {
        return Cache::remember('char_kd_'.$type.'_'.$charID, 3600, function () use ($charID, $type) {
            return (object) array_map('intval', (array) (DB::connection('log')->selectOne(str_replace('{{condition}}', match ($type) {
                'pvp' => "CHARINDEX('My: no job, Neutral,', lec.strDesc) > 0 AND CHARINDEX('): no job, Neutral, ', lec.strDesc) > 0",
                'job' => "CHARINDEX(', Neutral, no freebattle team', lec.strDesc) > 0 AND CHARINDEX(', Neutral, no freebattle team', lec.strDesc, CHARINDEX(', Neutral, no freebattle team', lec.strDesc) + 1) > 0",
            }, '
                    SELECT
                        (SELECT COUNT(*)
                            FROM '.DB::connection('log')->getDatabaseName().'.dbo._LogEventChar lec
                            INNER JOIN '.DB::connection('shard')->getDatabaseName().".[dbo].[_Char] k
                                ON k.CharName16 COLLATE Latin1_General_CI_AS = SUBSTRING(lec.strDesc, CHARINDEX('(', lec.strDesc) + 1, CHARINDEX(')', lec.strDesc) - CHARINDEX('(', lec.strDesc) - 1) COLLATE Latin1_General_CI_AS
                            WHERE lec.EventID = 20
                                AND k.CharID = ?
                                AND {{condition}}) AS [kill],
                        (SELECT COUNT(*)
                            FROM ".DB::connection('log')->getDatabaseName().'.dbo._LogEventChar lec
                            WHERE lec.EventID = 20
                                AND lec.CharID = ?
                                AND {{condition}}) AS [death]
                '), [$charID, $charID]) ?? ['kill' => 0, 'death' => 0])
            );
        });
    }

    /**
     * PvP or job kill/death ranking.
     *
     * @param  string  $type  Either "pvp" or "job".
     * @param  int|null  $limit
     */
    public static function getKDRanking(string $type = 'pvp', $limit = 25)
    {
        return Cache::remember('kd_ranking_'.$type.'_'.($limit ?? 'all'), 3600, function () use ($limit, $type) {
            return DB::connection('log')
                ->table(DB::raw(str_replace('{{condition}}', match ($type) {
                    'pvp' => "CHARINDEX('My: no job, Neutral,', strDesc) > 0 AND CHARINDEX('): no job, Neutral, ', strDesc) > 0",
                    'job' => "CHARINDEX(', Neutral, no freebattle team', strDesc) > 0 AND CHARINDEX(', Neutral, no freebattle team', strDesc, CHARINDEX(', Neutral, no freebattle team', strDesc) + 1) > 0",
                }, "(
                    SELECT
                        k.CharName,
                        k.[kill],
                        ISNULL(d.[death], 0) AS [death]
                    FROM (
                        SELECT
                            SUBSTRING(strDesc, CHARINDEX('(', strDesc) + 1, CHARINDEX(')', strDesc) - CHARINDEX('(', strDesc) - 1) AS CharName,
                            COUNT(*) AS [kill]
                        FROM ".DB::connection('log')->getDatabaseName().".dbo._LogEventChar
                        WHERE EventID = 20
                            AND CHARINDEX('(', strDesc) > 0
                            AND CHARINDEX(')', strDesc) > CHARINDEX('(', strDesc)
                            AND {{condition}}
                        GROUP BY SUBSTRING(strDesc, CHARINDEX('(', strDesc) + 1, CHARINDEX(')', strDesc) - CHARINDEX('(', strDesc) - 1)
                    ) AS k
                    LEFT JOIN (
                        SELECT
                            _Char.CharName16 AS CharName,
                            COUNT(*) AS [death]
                        FROM ".DB::connection('log')->getDatabaseName().'.dbo._LogEventChar
                        INNER JOIN '.DB::connection('shard')->getDatabaseName().'.dbo._Char ON _Char.CharID = _LogEventChar.CharID
                        WHERE _LogEventChar.EventID = 20
                            AND {{condition}}
                        GROUP BY _Char.CharName16
                    ) AS d ON k.CharName = d.CharName COLLATE Latin1_General_CI_AS
                ) AS ranking')))
                ->orderByDesc('kill')
                ->limit($limit)
                ->get();
        });
    }
}
