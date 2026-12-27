<?php

namespace App\Models\SRO\Shard;

use App\Services\TextDataService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Items extends Model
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
    protected $table = 'dbo._Items';

    /**
     * The table primary Key
     *
     * @var string
     */
    protected $primaryKey = 'ID64';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'ID64',
    ];

    /**
     * @var array
     */
    protected $casts = [

    ];

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Item names and icons keyed by serial, cached per serial set.
     *
     * @param  array<int, int|string>  $serials
     * @return array<int|string, array<string, mixed>>
     */
    public static function getItemNameBySerial($serials): array
    {
        if (empty($serials)) {
            return [];
        }

        return Cache::remember('globals_history_serial_'.md5(implode(',', $serials)), config('global.cache.character_info', 86400), static function () use ($serials) {
            $items = self::select(
                '_Items.Serial64',
                '_Items.OptLevel',
                '_RefObjCommon.NameStrID128 as NameStrID',
                DB::raw("REPLACE(REPLACE(_RefObjCommon.AssocFileIcon128, '\\', '/'), '.ddj', '') as IconPath")
            )
                ->join('_RefObjCommon', '_Items.RefItemID', '=', '_RefObjCommon.ID')
                ->whereIn('Serial64', $serials)
                ->get();

            $names = app(TextDataService::class)->getMany($items->pluck('NameStrID')->filter()->unique()->values()->all());

            return $items->map(static function ($item) use ($names) {
                $data = $item->toArray();
                $data['ItemName'] = $names[$item->NameStrID] ?? $item->NameStrID;
                unset($data['NameStrID']);

                return $data;
            })->keyBy('Serial64')->toArray();
        });
    }
}
