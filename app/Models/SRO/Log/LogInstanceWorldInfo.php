<?php

namespace App\Models\SRO\Log;

use App\Models\SRO\Shard\Char;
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

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The character this instance world log entry belongs to.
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

    private static function tableExists(): bool
    {
        return DB::connection('log')->getSchemaBuilder()->hasTable('dbo._LogInstanceWorldInfo');
    }

    /**
     * Unique kill ranking, optionally limited to the current month.
     *
     * @param  bool  $monthly  Limit the ranking to the current month.
     * @param  int|null  $limit
     */
    public static function getUniqueRanking(bool $monthly = false, $limit = 25)
    {
        return Cache::remember('unique_ranking_'.($monthly ? 'monthly' : 'all').'_'.($limit ?? 'all'), config('global.cache.ranking_unique', 600), function () use ($monthly, $limit) {
            if (! self::tableExists()) {
                return collect();
            }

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
                ->when($monthly, fn ($query) => $query->where('_LogInstanceWorldInfo.EventTime', '>=', Carbon::now()->startOfMonth()))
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
     * Latest unique kills and spawns, optionally for a single character.
     *
     * @param  int|null  $charID  Optional character ID filter.
     * @param  int|null  $limit
     */
    public static function getUniqueKill($charID = null, $limit = 25)
    {
        return Cache::remember('unique_history_'.($charID ?? 'all').'_'.($limit ?? 'all'), config('global.cache.unique_history', 600), function () use ($charID, $limit) {
            if (! self::tableExists()) {
                return collect();
            }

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
                ->when($charID !== null, fn ($query) => $query->where('_LogInstanceWorldInfo.CharID', $charID))
                ->orderByDesc('_LogInstanceWorldInfo.EventTime')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Top unique killers per unique.
     *
     * @param  int  $limit
     */
    public static function getAdvancedUniqueKill($limit = 5)
    {
        return Cache::remember('uniques_advanced_top_'.($limit ?? 'all'), config('global.cache.unique_history', 600), function () use ($limit) {
            if (! self::tableExists()) {
                return collect();
            }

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

    /**
     * Total unique points earned by a character, cached per character.
     *
     * @param  int  $charID
     * @return int
     */
    public static function getCharUniquePoint($charID)
    {
        return Cache::remember("char_unique_points_{$charID}", config('global.cache.character_info', 86400), function () use ($charID) {
            if (! self::tableExists()) {
                return 0;
            }

            $uniques = collect(config('ranking.uniques'));

            if ($uniques->isEmpty()) {
                return 0;
            }

            $points = self::query()
                ->where('_LogInstanceWorldInfo.CharID', $charID)
                ->where('_LogInstanceWorldInfo.ValueCodeName128', 'KILL_UNIQUE_MONSTER')
                ->whereIn('_LogInstanceWorldInfo.Value', $uniques->keys()->all())
                ->selectRaw(
                    'SUM(CASE '.$uniques->map(fn ($unique, $code) => 'WHEN _LogInstanceWorldInfo.Value = ? THEN ?')->implode(' ').' ELSE 0 END) AS Points',
                    $uniques->flatMap(fn ($unique, $code) => [$code, $unique['points']])->all()
                )
                ->value('Points');

            return (int) ($points ?? 0);
        });
    }

    /**
     * Unique kills and points for a character.
     *
     * @param  int  $charID
     */
    public static function getCharAdvancedUniqueKill($charID)
    {
        return Cache::remember('char_'.$charID.'_advanced_unique_kill', config('global.cache.unique_history', 600), function () use ($charID) {
            if (! self::tableExists()) {
                return collect();
            }

            return self::select('_LogInstanceWorldInfo.Value')
                ->selectRaw('COUNT(*) AS Kills')
                ->selectRaw(
                    'SUM(CASE '.collect(config('ranking.uniques'))->map(fn ($unique, $code) => 'WHEN _LogInstanceWorldInfo.Value = ? THEN ?')->implode(' ').' ELSE 0 END) AS Points',
                    collect(config('ranking.uniques'))->flatMap(fn ($unique, $code) => [$code, $unique['points']])->all()
                )
                ->where('_LogInstanceWorldInfo.CharID', $charID)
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
}
