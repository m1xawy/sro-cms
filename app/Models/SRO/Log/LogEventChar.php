<?php

namespace App\Models\SRO\Log;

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

    /**
     * Latest PvP kills for history pages / widgets.
     */
    public static function getPvpKill($limit = 25)
    {
        return Cache::remember('pvp_kill_logs_'.($limit ?? 'all'), 3600, function () use ($limit) {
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
                                )
                            ELSE NULL
                        END AS KillerCharName
                    FROM ".DB::connection('log')->getDatabaseName().".dbo._LogEventChar lec
                    WHERE lec.EventID = 20
                        AND CHARINDEX('My: no job, Neutral,', lec.strDesc) > 0
                        AND CHARINDEX('): no job, Neutral, ', lec.strDesc) > 0
                ) AS LogEventChar"))
                ->leftJoin(
                    DB::raw(DB::connection('shard')->getDatabaseName().'.[dbo].[_Char] AS k'),
                    DB::raw('k.CharName16 COLLATE Latin1_General_CI_AS'),
                    '=',
                    DB::raw('LogEventChar.KillerCharName COLLATE Latin1_General_CI_AS')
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
                ->orderBy('LogEventChar.EventTime', 'desc')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Latest job kills for history pages / widgets.
     */
    public static function getJobKill($limit = 25)
    {
        return Cache::remember('job_kill_logs_'.($limit ?? 'all'), 3600, function () use ($limit) {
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
                                )
                            ELSE NULL
                        END AS KillerCharName
                    FROM ".DB::connection('log')->getDatabaseName().".dbo._LogEventChar lec
                    WHERE lec.EventID = 20
                        AND CHARINDEX(', Neutral, no freebattle team', lec.strDesc) > 0
                        AND CHARINDEX(', Neutral, no freebattle team', lec.strDesc, CHARINDEX(', Neutral, no freebattle team', lec.strDesc) + 1) > 0
                ) AS LogEventChar"))
                ->leftJoin(
                    DB::raw(DB::connection('shard')->getDatabaseName().'.[dbo].[_Char] AS k'),
                    DB::raw('k.CharName16 COLLATE Latin1_General_CI_AS'),
                    '=',
                    DB::raw('LogEventChar.KillerCharName COLLATE Latin1_General_CI_AS')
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
                ->orderBy('LogEventChar.EventTime', 'desc')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Latest PvP kills made by a character.
     */
    public static function getCharPvpKill($charID, $limit = 5)
    {
        return Cache::remember('char_'.$charID.'_pvp_kill_logs_'.($limit ?? 'all'), 3600, function () use ($charID, $limit) {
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
                                )
                            ELSE NULL
                        END AS KillerCharName
                    FROM ".DB::connection('log')->getDatabaseName().".dbo._LogEventChar lec
                    WHERE lec.EventID = 20
                        AND CHARINDEX('My: no job, Neutral,', lec.strDesc) > 0
                        AND CHARINDEX('): no job, Neutral, ', lec.strDesc) > 0
                ) AS LogEventChar"))
                ->leftJoin(
                    DB::raw(DB::connection('shard')->getDatabaseName().'.[dbo].[_Char] AS k'),
                    DB::raw('k.CharName16 COLLATE Latin1_General_CI_AS'),
                    '=',
                    DB::raw('LogEventChar.KillerCharName COLLATE Latin1_General_CI_AS')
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
                ->where('k.CharID', $charID)
                ->orderBy('LogEventChar.EventTime', 'desc')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Latest job kills made by a character.
     */
    public static function getCharJobKill($charID, $limit = 5)
    {
        return Cache::remember('char_'.$charID.'_job_kill_logs_'.($limit ?? 'all'), 3600, function () use ($charID, $limit) {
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
                                )
                            ELSE NULL
                        END AS KillerCharName
                    FROM ".DB::connection('log')->getDatabaseName().".dbo._LogEventChar lec
                    WHERE lec.EventID = 20
                        AND CHARINDEX(', Neutral, no freebattle team', lec.strDesc) > 0
                        AND CHARINDEX(', Neutral, no freebattle team', lec.strDesc, CHARINDEX(', Neutral, no freebattle team', lec.strDesc) + 1) > 0
                ) AS LogEventChar"))
                ->leftJoin(
                    DB::raw(DB::connection('shard')->getDatabaseName().'.[dbo].[_Char] AS k'),
                    DB::raw('k.CharName16 COLLATE Latin1_General_CI_AS'),
                    '=',
                    DB::raw('LogEventChar.KillerCharName COLLATE Latin1_General_CI_AS')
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
                ->where('k.CharID', $charID)
                ->orderBy('LogEventChar.EventTime', 'desc')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * PvP kill/death counters (K/D) for a character.
     */
    public static function getCharPvpKD($charID)
    {
        return Cache::remember('char_pvp_kd_'.$charID, 3600, function () use ($charID) {
            $row = DB::connection('log')->selectOne('
                SELECT
                    (SELECT COUNT(*)
                        FROM '.DB::connection('log')->getDatabaseName().'.dbo._LogEventChar lec
                        INNER JOIN '.DB::connection('shard')->getDatabaseName().".[dbo].[_Char] k
                            ON k.CharName16 COLLATE Latin1_General_CI_AS = SUBSTRING(lec.strDesc, CHARINDEX('(', lec.strDesc) + 1, CHARINDEX(')', lec.strDesc) - CHARINDEX('(', lec.strDesc) - 1) COLLATE Latin1_General_CI_AS
                        WHERE lec.EventID = 20
                            AND k.CharID = ?
                            AND CHARINDEX('My: no job, Neutral,', lec.strDesc) > 0
                            AND CHARINDEX('): no job, Neutral, ', lec.strDesc) > 0) AS [kill],
                    (SELECT COUNT(*)
                        FROM ".DB::connection('log')->getDatabaseName().".dbo._LogEventChar lec
                        WHERE lec.EventID = 20
                            AND lec.CharID = ?
                            AND CHARINDEX('My: no job, Neutral,', lec.strDesc) > 0
                            AND CHARINDEX('): no job, Neutral, ', lec.strDesc) > 0) AS [death]
            ", [$charID, $charID]);

            return (object) [
                'kill' => (int) ($row->kill ?? 0),
                'death' => (int) ($row->death ?? 0),
            ];
        });
    }

    /**
     * Job kill/death counters (K/D) for a character.
     */
    public static function getCharJobKD($charID)
    {
        return Cache::remember('char_job_kd_'.$charID, 3600, function () use ($charID) {
            $row = DB::connection('log')->selectOne('
                SELECT
                    (SELECT COUNT(*)
                        FROM '.DB::connection('log')->getDatabaseName().'.dbo._LogEventChar lec
                        INNER JOIN '.DB::connection('shard')->getDatabaseName().".[dbo].[_Char] k
                            ON k.CharName16 COLLATE Latin1_General_CI_AS = SUBSTRING(lec.strDesc, CHARINDEX('(', lec.strDesc) + 1, CHARINDEX(')', lec.strDesc) - CHARINDEX('(', lec.strDesc) - 1) COLLATE Latin1_General_CI_AS
                        WHERE lec.EventID = 20
                            AND k.CharID = ?
                            AND CHARINDEX(', Neutral, no freebattle team', lec.strDesc) > 0
                            AND CHARINDEX(', Neutral, no freebattle team', lec.strDesc, CHARINDEX(', Neutral, no freebattle team', lec.strDesc) + 1) > 0) AS [kill],
                    (SELECT COUNT(*)
                        FROM ".DB::connection('log')->getDatabaseName().".dbo._LogEventChar lec
                        WHERE lec.EventID = 20
                            AND lec.CharID = ?
                            AND CHARINDEX(', Neutral, no freebattle team', lec.strDesc) > 0
                            AND CHARINDEX(', Neutral, no freebattle team', lec.strDesc, CHARINDEX(', Neutral, no freebattle team', lec.strDesc) + 1) > 0) AS [death]
            ", [$charID, $charID]);

            return (object) [
                'kill' => (int) ($row->kill ?? 0),
                'death' => (int) ($row->death ?? 0),
            ];
        });
    }

    /**
     * PvP kill/death ranking.
     */
    public static function getPvpKDRanking($limit = 25)
    {
        return Cache::remember('pvp_kd_ranking_'.($limit ?? 'all'), 3600, function () use ($limit) {
            return DB::connection('log')
                ->table(DB::raw("(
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
                            AND CHARINDEX('My: no job, Neutral,', strDesc) > 0
                            AND CHARINDEX('): no job, Neutral, ', strDesc) > 0
                        GROUP BY SUBSTRING(strDesc, CHARINDEX('(', strDesc) + 1, CHARINDEX(')', strDesc) - CHARINDEX('(', strDesc) - 1)
                    ) AS k
                    LEFT JOIN (
                        SELECT
                            _Char.CharName16 AS CharName,
                            COUNT(*) AS [death]
                        FROM ".DB::connection('log')->getDatabaseName().'.dbo._LogEventChar
                        INNER JOIN '.DB::connection('shard')->getDatabaseName().".dbo._Char ON _Char.CharID = _LogEventChar.CharID
                        WHERE _LogEventChar.EventID = 20
                            AND CHARINDEX('My: no job, Neutral,', strDesc) > 0
                            AND CHARINDEX('): no job, Neutral, ', strDesc) > 0
                        GROUP BY _Char.CharName16
                    ) AS d ON k.CharName = d.CharName COLLATE Latin1_General_CI_AS
                ) AS ranking"))
                ->orderByDesc('kill')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Job kill/death ranking.
     */
    public static function getJobKDRanking($limit = 25)
    {
        return Cache::remember('job_kd_ranking_'.($limit ?? 'all'), 3600, function () use ($limit) {
            return DB::connection('log')
                ->table(DB::raw("(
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
                            AND CHARINDEX(', Neutral, no freebattle team', strDesc) > 0
                            AND CHARINDEX(', Neutral, no freebattle team', strDesc, CHARINDEX(', Neutral, no freebattle team', strDesc) + 1) > 0
                        GROUP BY SUBSTRING(strDesc, CHARINDEX('(', strDesc) + 1, CHARINDEX(')', strDesc) - CHARINDEX('(', strDesc) - 1)
                    ) AS k
                    LEFT JOIN (
                        SELECT
                            _Char.CharName16 AS CharName,
                            COUNT(*) AS [death]
                        FROM ".DB::connection('log')->getDatabaseName().'.dbo._LogEventChar
                        INNER JOIN '.DB::connection('shard')->getDatabaseName().".dbo._Char ON _Char.CharID = _LogEventChar.CharID
                        WHERE _LogEventChar.EventID = 20
                            AND CHARINDEX(', Neutral, no freebattle team', strDesc) > 0
                            AND CHARINDEX(', Neutral, no freebattle team', strDesc, CHARINDEX(', Neutral, no freebattle team', strDesc) + 1) > 0
                        GROUP BY _Char.CharName16
                    ) AS d ON k.CharName = d.CharName COLLATE Latin1_General_CI_AS
                ) AS ranking"))
                ->orderByDesc('kill')
                ->limit($limit)
                ->get();
        });
    }
}
