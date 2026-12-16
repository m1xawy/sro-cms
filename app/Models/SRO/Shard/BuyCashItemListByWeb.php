<?php

namespace App\Models\SRO\Shard;

use App\Models\SRO\Account\TbUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BuyCashItemListByWeb extends Model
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
    protected $table = 'dbo._BuyCashItemList_By_Web';

    /**
     * The table primary Key
     *
     * @var string
     */
    protected $primaryKey = 'IDX';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [

    ];

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The game account that owns this web chest entry.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function tbUser()
    {
        return $this->belongsTo(TbUser::class, 'JID', 'JID');
    }

    // ---------------------------------------------------------------------
    // Static write (create / update)
    // ---------------------------------------------------------------------

    /**
     * Queue an item for delivery through the web cash item tables.
     *
     * @throws \InvalidArgumentException
     */
    public static function addItemToChest(Char $char, int $itemID, int $quantity, string $itemCode): void
    {
        try {
            $jid = $char->user?->UserJID;
            if (! $jid) {
                throw new \InvalidArgumentException('Character not found in _User');
            }

            $accountPdo = DB::connection('account')->getPdo();

            $stmt1 = $accountPdo->prepare("INSERT INTO WEB_ITEM_GIVE_LIST VALUES (:jid, 64, :charid, 130, :itemcode, NULL, 'SN_' + :itemcodestr, 1, 0, 0, 0, 0, 0, 'Web', 0, GETDATE(), NULL, NULL, NULL)");
            $stmt1->execute([
                ':jid' => $jid,
                ':charid' => $char->CharID,
                ':itemcode' => $itemCode,
                ':itemcodestr' => $itemCode,
            ]);

            $identity = (int) $accountPdo->lastInsertId();

            $shardPdo = DB::connection('shard')->getPdo();
            $stmt2 = $shardPdo->prepare("INSERT INTO _BuyCashItemList_By_Web VALUES (:id, :jid2, 1, 'SN_' + :itemcodestr2, :count, :itemid, :totalcount, GETDATE(), NULL, NULL, NULL, NULL, NULL, NULL)");
            $stmt2->execute([
                ':id' => $identity,
                ':jid2' => $jid,
                ':itemcodestr2' => $itemCode,
                ':count' => $quantity,
                ':itemid' => $itemID,
                ':totalcount' => $quantity,
            ]);
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new \InvalidArgumentException($e->getMessage());
        }
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Paginated web chest items for an account, cached per account and page.
     *
     * @param  int|string  $JID
     * @param  int|null  $page
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public static function getWebChest($JID, $page = null)
    {
        return Cache::remember(
            'character_info_web_chest_'.$JID.'_page_'.($page ?? request()->get('page', 1)),
            config('global.cache.character_info', 86400),
            fn () => self::select(
                '_BuyCashItemList_By_Web.*',
                DB::raw((config('global.server.version') === 'vSRO' ? '_ItemNameDesc.RealName' : '_Rigid_ItemNameDesc.ENG').' as ItemName'),
                DB::raw("REPLACE(REPLACE(_RefObjCommon.AssocFileIcon128, '\\\\', '/'), '.ddj', '') as IconPath")
            )
                ->join('_RefObjCommon', '_BuyCashItemList_By_Web.RefItemID', '=', '_RefObjCommon.ID')
                ->leftJoin(
                    DB::raw(DB::connection('account')->getDatabaseName().'.dbo.'.(config('global.server.version') === 'vSRO' ? '_ItemNameDesc' : '_Rigid_ItemNameDesc')),
                    (config('global.server.version') === 'vSRO' ? '_ItemNameDesc.NameStrID' : '_Rigid_ItemNameDesc.StrID'),
                    '=',
                    '_RefObjCommon.NameStrID128'
                )
                ->join('_RefObjItem', '_RefObjCommon.Link', '=', '_RefObjItem.ID')
                ->join('_User', '_BuyCashItemList_By_Web.JID', '=', '_User.UserJID')
                ->join('_Char', '_User.CharID', '=', '_Char.CharID')
                ->where('_BuyCashItemList_By_Web.JID', $JID)
                ->where('_BuyCashItemList_By_Web.RefItemID', '!=', 0)
                ->orderBy('_BuyCashItemList_By_Web.RegDate', 'desc')
                ->paginate(10, ['*'], 'page', $page ?? request()->get('page', 1))
        );
    }
}
