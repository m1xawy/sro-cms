<?php

namespace App\Models\SRO\Log;

use App\Models\SRO\Shard\Char;
use App\Models\SRO\Shard\Items;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LogChatMessage extends Model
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
    protected $table = 'dbo._LogChatMessage';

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
     * The character that sent this chat message.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function char()
    {
        return $this->belongsTo(Char::class, 'CharName', 'CharName16');
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    private static function tableExists(): bool
    {
        return DB::connection('log')->getSchemaBuilder()->hasTable('dbo._LogChatMessage');
    }

    /**
     * Latest global chat messages, optionally limited to a single character.
     *
     * @param  string|null  $CharName
     * @param  int|null  $limit
     */
    public static function getGlobalChat($CharName = null, $limit = 25)
    {
        $data = Cache::remember('global_chat_'.($CharName ?? 'all').'_'.($limit ?? 'all'), config('global.cache.globals_history', 600), function () use ($limit, $CharName) {
            if (! self::tableExists()) {
                return collect();
            }

            return self::select([
                '_Char.CharID',
                '_Char.RefObjID',
                '_LogChatMessage.CharName',
                '_LogChatMessage.EventTime',
                '_LogChatMessage.Comment',
            ])
                ->leftJoin(DB::raw(DB::connection('shard')->getDatabaseName().'.dbo._Char'), function ($join) {
                    $join->on(DB::raw('_Char.CharName16 COLLATE Latin1_General_CI_AS'), '=', DB::raw('_LogChatMessage.CharName COLLATE Latin1_General_CI_AS'));
                })
                ->where('_LogChatMessage.TargetName', '[YELL]')
                ->when($CharName !== null, function ($query) use ($CharName) {
                    $query->where('_LogChatMessage.CharName', $CharName);
                })
                ->orderByDesc('_LogChatMessage.EventTime')
                ->limit($limit)
                ->get();
        });

        foreach ($data as $value) {
            preg_match_all('/\d{19}/', $value->Comment, $matches);
            $serials = $matches[0] ?? [];

            if (! empty($serials) && config('global.server.version') !== 'vSRO') {
                $items = Items::getItemNameBySerial($serials);

                foreach ($serials as $serial) {
                    if (isset($items[$serial])) {
                        $value->Comment = str_replace($serial, '<'.$items[$serial]['ItemName'].'>', $value->Comment);
                    } else {
                        $value->Comment = str_replace($serial, '<Unknown>', $value->Comment);
                    }
                }
            }
        }

        return $data;
    }
}
