<?php

namespace App\Models\SRO\Log;

use App\Models\SRO\Shard\Char;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LogEventItem extends Model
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
    protected $table = 'dbo._LogEventItem';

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
     * The character this item event log entry belongs to.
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
     * Latest item enchant (plus) logs.
     */
    public static function getItemPlus($limit = 25)
    {
        return Cache::remember('item_plus_logs_'.($limit ?? 'all'), 600, function () use ($limit) {
            return DB::connection('log')->select('
                SELECT TOP '.(int) $limit."
                    li.CharID,
                    li.ItemRefID,
                    li.Serial64,
                    li.EventTime,
                    c.CharName16,
                    c.CurLevel,
                    CEILING(ri.ItemClass / 3.0) AS Degree,
                    REPLACE(REPLACE(rc.AssocFileIcon128, '\\', '/'), '.ddj', '') AS ItemIcon,
                    rc.CodeName128 AS ItemCode,
                    ".(config('global.server.version') === 'vSRO' ? 'ind.RealName' : 'ind.ENG')." AS ItemName,
                    CAST(SUBSTRING(
                        li.strDesc,
                        CHARINDEX('[Opt: +', li.strDesc) + 7,
                        CHARINDEX(']', li.strDesc, CHARINDEX('[Opt: +', li.strDesc)) - (CHARINDEX('[Opt: +', li.strDesc) + 7)
                    ) AS INT) AS PlusValue,
                    CASE
                        WHEN rc.CodeName128 LIKE '%A_RARE%' THEN 'SOS'
                        WHEN rc.CodeName128 LIKE '%B_RARE%' THEN 'SOM'
                        WHEN rc.CodeName128 LIKE '%C_RARE%' THEN 'SUN'
                        ELSE 'NOR'
                    END AS Type
                FROM ".DB::connection('log')->getDatabaseName().'.dbo._LogEventItem li WITH(NOLOCK)
                LEFT JOIN '.DB::connection('shard')->getDatabaseName().'.dbo._Char c WITH(NOLOCK) ON c.CharID = li.CharID
                LEFT JOIN '.DB::connection('shard')->getDatabaseName().'.dbo._RefObjCommon rc WITH(NOLOCK) ON li.ItemRefID = rc.ID
                LEFT JOIN '.DB::connection('shard')->getDatabaseName().'.dbo._RefObjItem ri WITH(NOLOCK) ON rc.Link = ri.ID
                LEFT JOIN '.DB::connection('account')->getDatabaseName().(config('global.server.version') === 'vSRO'
                    ? '.dbo._ItemNameDesc ind WITH(NOLOCK) ON ind.NameStrID = rc.NameStrID128'
                    : '.dbo._Rigid_ItemNameDesc ind WITH(NOLOCK) ON ind.StrID = rc.NameStrID128')."
                WHERE li.EventTime IS NOT NULL
                    AND li.Operation IN (30, 114)
                    AND CHARINDEX('[Opt: +', li.strDesc) > 0
                    AND CHARINDEX(']', li.strDesc, CHARINDEX('[Opt: +', li.strDesc)) > CHARINDEX('[Opt: +', li.strDesc) + 7
                    AND ISNUMERIC(SUBSTRING(
                        li.strDesc,
                        CHARINDEX('[Opt: +', li.strDesc) + 7,
                        CHARINDEX(']', li.strDesc, CHARINDEX('[Opt: +', li.strDesc)) - (CHARINDEX('[Opt: +', li.strDesc) + 7)
                    )) = 1
                    AND CAST(SUBSTRING(
                        li.strDesc,
                        CHARINDEX('[Opt: +', li.strDesc) + 7,
                        CHARINDEX(']', li.strDesc, CHARINDEX('[Opt: +', li.strDesc)) - (CHARINDEX('[Opt: +', li.strDesc) + 7)
                    ) AS INT) >= 8
                    AND CEILING(ri.ItemClass / 3.0) >= 8
                    AND rc.CodeName128 LIKE '%C_RARE%'
                ORDER BY li.EventTime DESC
            ");
        });
    }

    /**
     * Latest rare item drop logs.
     */
    public static function getItemDrop($limit = 25)
    {
        return Cache::remember('item_drop_logs_'.($limit ?? 'all'), 600, function () use ($limit) {
            return DB::connection('log')->select('
                SELECT TOP '.(int) $limit."
                    li.CharID,
                    li.ItemRefID,
                    li.Serial64,
                    li.EventTime,
                    c.CharName16,
                    c.CurLevel,
                    CEILING(ri.ItemClass / 3.0) AS Degree,
                    REPLACE(REPLACE(rc.AssocFileIcon128, '\\', '/'), '.ddj', '') AS ItemIcon,
                    rc.CodeName128 AS ItemCode,
                    ".(config('global.server.version') === 'vSRO' ? 'ind.RealName' : 'ind.ENG')." AS ItemName,
                    CASE
                        WHEN CHARINDEX('MOB_', li.strDesc) > 0
                        AND CHARINDEX(',', li.strDesc + ',', CHARINDEX('MOB_', li.strDesc)) > CHARINDEX('MOB_', li.strDesc)
                        THEN SUBSTRING(
                            li.strDesc,
                            CHARINDEX('MOB_', li.strDesc),
                            CHARINDEX(',', li.strDesc + ',', CHARINDEX('MOB_', li.strDesc)) - CHARINDEX('MOB_', li.strDesc)
                        )
                        ELSE NULL
                    END AS MobCode,
                    ".(config('global.server.version') === 'vSRO' ? 'mnd.RealName' : 'mnd.ENG')." AS MobName,
                    CASE
                        WHEN rc.CodeName128 LIKE '%A_RARE%' THEN 'SOS'
                        WHEN rc.CodeName128 LIKE '%B_RARE%' THEN 'SOM'
                        WHEN rc.CodeName128 LIKE '%C_RARE%' THEN 'SUN'
                        ELSE 'NOR'
                    END AS Type
                FROM ".DB::connection('log')->getDatabaseName().'.dbo._LogEventItem li WITH(NOLOCK)
                LEFT JOIN '.DB::connection('shard')->getDatabaseName().'.dbo._Char c WITH(NOLOCK) ON c.CharID = li.CharID
                LEFT JOIN '.DB::connection('shard')->getDatabaseName().'.dbo._RefObjCommon rc WITH(NOLOCK) ON li.ItemRefID = rc.ID
                LEFT JOIN '.DB::connection('shard')->getDatabaseName().'.dbo._RefObjItem ri WITH(NOLOCK) ON rc.Link = ri.ID
                LEFT JOIN '.DB::connection('account')->getDatabaseName().(config('global.server.version') === 'vSRO'
                    ? '.dbo._ItemNameDesc ind WITH(NOLOCK) ON ind.NameStrID = rc.NameStrID128'
                    : '.dbo._Rigid_ItemNameDesc ind WITH(NOLOCK) ON ind.StrID = rc.NameStrID128').'
                LEFT JOIN '.DB::connection('shard')->getDatabaseName().".dbo._RefObjCommon AS MobRef WITH(NOLOCK)
                    ON CASE
                        WHEN CHARINDEX('MOB_', li.strDesc) > 0
                        AND CHARINDEX(',', li.strDesc + ',', CHARINDEX('MOB_', li.strDesc)) > CHARINDEX('MOB_', li.strDesc)
                        THEN SUBSTRING(
                            li.strDesc,
                            CHARINDEX('MOB_', li.strDesc),
                            CHARINDEX(',', li.strDesc + ',', CHARINDEX('MOB_', li.strDesc)) - CHARINDEX('MOB_', li.strDesc)
                        )
                        ELSE NULL
                    END COLLATE DATABASE_DEFAULT = MobRef.CodeName128
                LEFT JOIN ".DB::connection('account')->getDatabaseName().(config('global.server.version') === 'vSRO'
                    ? '.dbo._ItemNameDesc AS mnd WITH(NOLOCK) ON mnd.NameStrID = MobRef.NameStrID128'
                    : '.dbo._Rigid_ItemNameDesc AS mnd WITH(NOLOCK) ON mnd.StrID = MobRef.NameStrID128')."
                WHERE li.EventTime IS NOT NULL
                    AND li.strDesc LIKE '%MOB_%'
                    AND (
                        rc.CodeName128 LIKE '%A_RARE%'
                        OR rc.CodeName128 LIKE '%B_RARE%'
                        OR rc.CodeName128 LIKE '%C_RARE%'
                    )
                ORDER BY li.EventTime DESC
            ");
        });
    }
}
