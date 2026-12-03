<?php

namespace App\Models\SRO\Log;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LogInstanceWorldInfo extends Model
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
    protected $table = 'dbo._LogInstanceWorldInfo';

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = ['*'];

    /**
     * Unique kill ranking.
     */
    public static function getUniqueRanking($limit = 25)
    {
        return Cache::remember('unique_ranking_'.($limit ?? 'all'), config('global.cache.ranking_unique', 600), function () use ($limit) {
            return self::select(
                '_Char.CharName16',
                '_Char.RefObjID',
                '_Char.CurLevel',
                '_Guild.ID',
                '_Guild.Name'
            )
                ->selectRaw(
                    'SUM(CASE '.collect(config('ranking.uniques'))->map(fn ($unique, $code) => 'WHEN _LogInstanceWorldInfo.Value = ? THEN ?')->implode(' ').' ELSE 0 END) AS Points',
                    collect(config('ranking.uniques'))->flatMap(fn ($unique, $code) => [$code, $unique['points']])->all()
                )
                ->join(DB::connection('shard')->getDatabaseName().'.dbo._Char', '_Char.CharID', '=', '_LogInstanceWorldInfo.CharID')
                ->join(DB::connection('shard')->getDatabaseName().'.dbo._Guild', '_Char.GuildID', '=', '_Guild.ID')
                ->whereIn('_LogInstanceWorldInfo.Value', array_keys(config('ranking.uniques')))
                ->where('_LogInstanceWorldInfo.ValueCodeName128', 'KILL_UNIQUE_MONSTER')
                ->groupBy(
                    '_Char.CharName16',
                    '_Char.RefObjID',
                    '_Char.CurLevel',
                    '_Guild.ID',
                    '_Guild.Name'
                )
                ->orderByDesc('Points')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Monthly unique kill ranking.
     */
    public static function getMonthlyUniqueRanking($limit = 25)
    {
        return Cache::remember('monthly_unique_ranking_'.($limit ?? 'all'), config('global.cache.ranking_unique', 600), function () use ($limit) {
            return self::select(
                '_Char.CharName16',
                '_Char.RefObjID',
                '_Char.CurLevel',
                '_Guild.ID',
                '_Guild.Name'
            )
                ->selectRaw(
                    'SUM(CASE '.collect(config('ranking.uniques'))->map(fn ($unique, $code) => 'WHEN _LogInstanceWorldInfo.Value = ? THEN ?')->implode(' ').' ELSE 0 END) AS Points',
                    collect(config('ranking.uniques'))->flatMap(fn ($unique, $code) => [$code, $unique['points']])->all()
                )
                ->join(DB::connection('shard')->getDatabaseName().'.dbo._Char', '_Char.CharID', '=', '_LogInstanceWorldInfo.CharID')
                ->join(DB::connection('shard')->getDatabaseName().'.dbo._Guild', '_Char.GuildID', '=', '_Guild.ID')
                ->whereIn('_LogInstanceWorldInfo.Value', array_keys(config('ranking.uniques')))
                ->where('_LogInstanceWorldInfo.ValueCodeName128', 'KILL_UNIQUE_MONSTER')
                ->where('_LogInstanceWorldInfo.EventTime', '>=', Carbon::now()->startOfMonth())
                ->groupBy(
                    '_Char.CharName16',
                    '_Char.RefObjID',
                    '_Char.CurLevel',
                    '_Guild.ID',
                    '_Guild.Name'
                )
                ->orderByDesc('Points')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Latest unique kills and spawns.
     */
    public static function getUniqueKill($limit = 25)
    {
        return Cache::remember('unique_history_'.($limit ?? 'all'), config('global.cache.unique_history', 600), function () use ($limit) {
            return self::select([
                '_LogInstanceWorldInfo.CharID',
                '_Char.CharName16',
                '_Char.RefObjID',
                '_Char.CurLevel',
                '_LogInstanceWorldInfo.ValueCodeName128',
                '_LogInstanceWorldInfo.Value',
                '_LogInstanceWorldInfo.WorldID',
                '_RefRegion.wRegionID',
                '_RefRegion.AreaName',
                '_LogInstanceWorldInfo.EventTime',
            ])
                ->leftJoin(DB::connection('shard')->getDatabaseName().'.dbo._Char', '_Char.CharID', '=', '_LogInstanceWorldInfo.CharID')
                ->leftJoin(DB::connection('shard')->getDatabaseName().'.dbo._RefRegion', '_RefRegion.wRegionID', '=', '_LogInstanceWorldInfo.WorldID')
                ->whereIn('_LogInstanceWorldInfo.Value', array_keys(config('ranking.uniques')))
                ->whereIn('_LogInstanceWorldInfo.ValueCodeName128', ['KILL_UNIQUE_MONSTER', 'SPAWN_UNIQUE_MONSTER'])
                ->orderByDesc('_LogInstanceWorldInfo.EventTime')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Latest unique kills and spawns for a character.
     */
    public static function getCharUniqueKill($CharID, $limit = 5)
    {
        return Cache::remember('char_'.$CharID.'_unique_history_'.($limit ?? 'all'), config('global.cache.unique_history', 600), function () use ($CharID, $limit) {
            return self::select([
                '_LogInstanceWorldInfo.CharID',
                '_Char.CharName16',
                '_Char.RefObjID',
                '_Char.CurLevel',
                '_LogInstanceWorldInfo.ValueCodeName128',
                '_LogInstanceWorldInfo.Value',
                '_LogInstanceWorldInfo.WorldID',
                '_RefRegion.wRegionID',
                '_RefRegion.AreaName',
                '_LogInstanceWorldInfo.EventTime',
            ])
                ->leftJoin(DB::connection('shard')->getDatabaseName().'.dbo._Char', '_Char.CharID', '=', '_LogInstanceWorldInfo.CharID')
                ->leftJoin(DB::connection('shard')->getDatabaseName().'.dbo._RefRegion', '_RefRegion.wRegionID', '=', '_LogInstanceWorldInfo.WorldID')
                ->whereIn('_LogInstanceWorldInfo.Value', array_keys(config('ranking.uniques')))
                ->whereIn('_LogInstanceWorldInfo.ValueCodeName128', ['KILL_UNIQUE_MONSTER', 'SPAWN_UNIQUE_MONSTER'])
                ->where('_LogInstanceWorldInfo.CharID', $CharID)
                ->orderByDesc('_LogInstanceWorldInfo.EventTime')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Unique kills and points for a character.
     */
    public static function getCharAdvancedUniqueKill($CharID)
    {
        return Cache::remember('char_'.$CharID.'_advanced_unique_kill', config('global.cache.unique_history', 600), function () use ($CharID) {
            return self::select('_LogInstanceWorldInfo.Value')
                ->selectRaw('COUNT(*) AS Kills')
                ->selectRaw(
                    'SUM(CASE '.collect(config('ranking.uniques'))->map(fn ($unique, $code) => 'WHEN _LogInstanceWorldInfo.Value = ? THEN ?')->implode(' ').' ELSE 0 END) AS Points',
                    collect(config('ranking.uniques'))->flatMap(fn ($unique, $code) => [$code, $unique['points']])->all()
                )
                ->where('_LogInstanceWorldInfo.CharID', $CharID)
                ->where('_LogInstanceWorldInfo.ValueCodeName128', 'KILL_UNIQUE_MONSTER')
                ->whereIn('_LogInstanceWorldInfo.Value', array_keys(config('ranking.uniques')))
                ->groupBy('_LogInstanceWorldInfo.Value')
                ->orderByDesc('Points')
                ->get()
                ->map(fn ($row) => (object) [
                    'Value' => $row->Value,
                    'Name' => config('ranking.uniques')[$row->Value]['name'] ?? $row->Value,
                    'Image' => config('ranking.uniques')[$row->Value]['image'] ?? null,
                    'Kills' => (int) $row->Kills,
                    'Points' => (int) $row->Points,
                ]);
        });
    }

    /**
     * Top unique killers per unique.
     */
    public static function getAdvancedUniqueKill($limit = 5)
    {
        return Cache::remember('uniques_advanced_top'.$limit, config('global.cache.unique_history', 600), function () use ($limit) {
            return collect(config('ranking.uniques'))->map(function ($unique, $value) use ($limit) {
                return self::select([
                    '_LogInstanceWorldInfo.CharID',
                    '_Char.CharName16',
                ])
                    ->join(DB::connection('shard')->getDatabaseName().'.dbo._Char', '_Char.CharID', '=', '_LogInstanceWorldInfo.CharID')
                    ->where('_LogInstanceWorldInfo.Value', $value)
                    ->where('_LogInstanceWorldInfo.ValueCodeName128', 'KILL_UNIQUE_MONSTER')
                    ->orderByDesc('_LogInstanceWorldInfo.EventTime')
                    ->limit(9999)
                    ->get()
                    ->groupBy(fn ($kill) => strtolower($kill->CharName16))
                    ->map(fn ($playerKills) => (object) [
                        'CharName16' => $playerKills->first()->CharName16 ?: 'Unknown',
                        'Kills' => $playerKills->count(),
                        'Points' => ($unique['points'] ?? 0) * $playerKills->count(),
                    ])
                    ->sortByDesc('Points')
                    ->take($limit)
                    ->values();
            });
        });
    }
}
