<?php

namespace App\Models\SRO\Account;

use App\Models\SRO\Shard\Char;
use App\Models\SRO\Shard\RefObjCommon;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BattlePass extends Model
{
    /**
     * The Database connection name for the model.
     *
     * @var string
     */
    protected $connection = 'account';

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
    protected $table = 'dbo.WEB_BattlePass';

    /**
     * The table primary Key.
     *
     * @var string
     */
    protected $primaryKey = 'ID';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'CharID',
        'IsPremium',
        'Points',
        'ClaimedItems',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'CharID' => 'integer',
        'IsPremium' => 'boolean',
        'Points' => 'integer',
    ];

    public const MAX_ADD_POINTS = 100;

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * The character that owns this battle pass progress.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function char()
    {
        return $this->belongsTo(Char::class, 'CharID', 'CharID');
    }

    // ---------------------------------------------------------------------
    // Static write (create / update)
    // ---------------------------------------------------------------------

    /**
     * The battle pass record for a character, creating a zeroed one when missing.
     *
     * @param  bool  $lock  Lock the row for the surrounding transaction.
     * @return static
     */
    public static function getOrCreateForChar(int $charID, bool $lock = false): self
    {
        try {
            $record = self::firstOrCreate(
                ['CharID' => $charID],
                [
                    'IsPremium' => 0,
                    'Points' => 0,
                    'ClaimedItems' => '',
                ]
            );
        } catch (QueryException $e) {
            // A concurrent request inserted the row first; reuse it.
            $record = self::where('CharID', $charID)->first();

            if (! $record) {
                throw $e;
            }
        }

        if (! $lock) {
            return $record;
        }

        return self::where('CharID', $charID)->lockForUpdate()->first() ?? $record;
    }

    /**
     * Invalidate the cached silk accessors after a balance change.
     *
     * @param  int  $jid  TB_User.JID for both server versions.
     */
    public static function forgetSilkCache(int $jid): void
    {
        Cache::forget("tb_user_silk_{$jid}");

        $muUser = config('global.server.version') === 'vSRO' ? null : TbUser::find($jid)?->muUser;
        if ($muUser) {
            Cache::forget("mu_user_silk_{$muUser->JID}");
        }
    }

    /**
     * Claim a free or VIP reward for a tier and deliver it to the character.
     *
     * @param  string  $claimType  Either "free" or "vip".
     * @return static
     */
    public static function claimReward(int $charID, int $tierID, string $claimType): self
    {
        $targetTier = self::getTierById($tierID);

        if (! $targetTier) {
            throw new \InvalidArgumentException('Tier not found');
        }

        $itemID = ($claimType === 'vip') ? $targetTier['vipItem']['itemID'] : $targetTier['freeItem']['itemID'];
        $quantity = ($claimType === 'vip') ? $targetTier['vipItem']['quantity'] : $targetTier['freeItem']['quantity'];
        $itemName = ($claimType === 'vip') ? $targetTier['vipItem']['name'] : $targetTier['freeItem']['name'];
        $tierLevel = (int) $targetTier['level'];
        $tiers = self::getAllTiers();

        $char = Char::find($charID);
        if (! $char) {
            throw new \InvalidArgumentException('Character does not exist');
        }

        $record = DB::connection('account')->transaction(function () use ($charID, $claimType, $itemID, $tierLevel, $tiers) {
            $record = self::getOrCreateForChar($charID, true);

            if ($claimType === 'vip' && ! $record->IsPremium) {
                throw new \InvalidArgumentException('You need Premium Pass to claim VIP rewards!');
            }

            if ($record->hasClaimedItem($itemID)) {
                throw new \InvalidArgumentException('You already claimed this item!');
            }

            $level = self::getProgress($record->Points, $tiers)['currentLevel'];
            if ($level < $tierLevel) {
                throw new \InvalidArgumentException('Not enough level to claim this item!');
            }

            $currentClaimed = $record->getClaimedItemsArray();
            $newClaimed = empty($currentClaimed) ? (string) $itemID : implode(',', $currentClaimed).','.$itemID;

            $record->update(['ClaimedItems' => $newClaimed]);

            return $record;
        });

        try {
            $char->deliverItem($itemID, $quantity);
        } catch (\Throwable $e) {
            // Roll the claim marker back so the reward can be retried.
            DB::connection('account')->transaction(function () use ($charID, $itemID) {
                $record = self::getOrCreateForChar($charID, true);
                $claimed = array_values(array_filter(
                    $record->getClaimedItemsArray(),
                    fn ($claimedItem) => (string) $claimedItem !== (string) $itemID
                ));

                $record->update(['ClaimedItems' => implode(',', $claimed)]);
            });

            throw $e;
        }

        self::notifyCharacter($charID, "Claimed x{$quantity} {$itemName}", 1);

        return $record;
    }

    /**
     * Activate the premium pass for a character using silk.
     *
     * @return int The remaining silk balance.
     */
    public static function purchasePremium(int $charID): int
    {
        if (! config('ingame.battlepass.premium_enabled')) {
            throw new \InvalidArgumentException('Premium Pass is currently disabled.');
        }

        $accountJID = Char::find($charID)?->user?->UserJID;
        if (! $accountJID) {
            throw new \InvalidArgumentException('Unable to get JID for this character');
        }

        $premiumPrice = (int) config('ingame.battlepass.premium_price');

        $remainingSilk = DB::connection('account')->transaction(function () use ($charID, $accountJID, $premiumPrice) {
            $record = self::getOrCreateForChar($charID, true);

            if ($record->IsPremium) {
                throw new \InvalidArgumentException('You are already premium!');
            }

            $currentSilk = self::getSilk($accountJID, null, true);
            if ($currentSilk < $premiumPrice) {
                throw new \InvalidArgumentException('Insufficient Silk amount. You need '.$premiumPrice.' Silk.');
            }

            $record->update(['IsPremium' => 1]);

            // Cross-database write last: if it fails the account transaction rolls back.
            TbUser::updateSilk($accountJID, self::silkType(), -$premiumPrice);

            return max(0, $currentSilk - $premiumPrice);
        });

        self::forgetSilkCache($accountJID);
        self::notifyCharacter($charID, 'Premium Pass activated!', 1);

        return $remainingSilk;
    }

    /**
     * Buy battle pass points with silk.
     *
     * @return int The remaining silk balance.
     */
    public static function purchasePoints(int $charID, int $qty): int
    {
        if ($qty <= 0 || $qty > 99) {
            throw new \InvalidArgumentException('Invalid quantity (1-99 allowed)');
        }

        $accountJID = Char::find($charID)?->user?->UserJID;
        if (! $accountJID) {
            throw new \InvalidArgumentException('Unable to get JID for this character');
        }

        $pointsPerPurchase = (int) config('ingame.battlepass.points_per_purchase');
        $silkPerPoint = (int) config('ingame.battlepass.silk_per_point');
        $totalCost = $qty * $silkPerPoint;

        $remainingSilk = DB::connection('account')->transaction(function () use ($charID, $qty, $accountJID, $pointsPerPurchase, $totalCost) {
            $record = self::getOrCreateForChar($charID, true);

            $currentSilk = self::getSilk($accountJID, null, true);
            if ($currentSilk < $totalCost) {
                throw new \InvalidArgumentException('Insufficient Silk amount. You need '.$totalCost.' Silk.');
            }

            $record->increment('Points', $qty * $pointsPerPurchase);

            // Cross-database write last: if it fails the account transaction rolls back.
            TbUser::updateSilk($accountJID, self::silkType(), -$totalCost);

            return max(0, $currentSilk - $totalCost);
        });

        self::forgetSilkCache($accountJID);
        self::notifyCharacter($charID, "Purchased {$qty}x points for the Battle Pass!", 1);

        return $remainingSilk;
    }

    /**
     * Add points to a character's battle pass record.
     */
    public static function addPoints(int $charID, int $points): bool
    {
        if ($points <= 0 || $points > self::MAX_ADD_POINTS) {
            throw new \InvalidArgumentException('Invalid points amount');
        }

        $record = self::getOrCreateForChar($charID);

        $result = (bool) $record->increment('Points', $points);

        if ($result) {
            self::notifyCharacter($charID, "+{$points} Battle Pass points added!", 1);
        }

        return $result;
    }

    // ---------------------------------------------------------------------
    // Static read
    // ---------------------------------------------------------------------

    /**
     * Resolve which silk type the battle pass spends.
     * null in config = auto select per server version.
     */
    public static function silkType(): int
    {
        $configured = config('ingame.battlepass.silk_type');
        if (is_int($configured) || (is_string($configured) && $configured !== '' && is_numeric($configured))) {
            return (int) $configured;
        }

        return config('global.server.version') === 'vSRO' ? 0 : 3;
    }

    /**
     * Read the current silk balance for an account, optionally for a specific silk type.
     */
    public static function getSilk(int $jid, ?int $type = null, bool $fresh = false): int
    {
        $type = $type ?? self::silkType();

        if (config('global.server.version') === 'vSRO') {
            $silk = $fresh
                ? SkSilk::where('JID', $jid)->first()
                : TbUser::find($jid)?->getSilk;

            return match ($type) {
                1 => (int) ($silk?->silk_gift ?? 0),
                2 => (int) ($silk?->silk_point ?? 0),
                default => (int) ($silk?->silk_own ?? 0),
            };
        }

        if ($fresh) {
            $muUser = TbUser::find($jid)?->muUser;

            return $muUser ? $muUser->getChangedSilk($type === 1 ? 1 : 3) : 0;
        }

        $silk = TbUser::find($jid)?->muUser?->getSilk;

        return match ($type) {
            1 => (int) ($silk?->Silk ?? 0),
            default => (int) ($silk?->PremiumSilk ?? 0),
        };
    }

    /**
     * Configured battle pass tiers with resolved item names and icons, cached.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getAllTiers(): array
    {
        $tiers = config('ingame.battlepass.tiers', []);
        if (empty($tiers)) {
            return [];
        }

        return Cache::remember('battle_pass_tiers_'.config('global.server.version', 'iSRO').'_'.md5(json_encode($tiers)), config('global.cache.character_info', 3600), function () use ($tiers) {
            $itemIds = collect($tiers)
                ->flatMap(fn ($tier) => [
                    $tier['free_item']['id'],
                    $tier['vip_item']['id'],
                ])
                ->filter()
                ->unique()
                ->values()
                ->all();

            $inventoryService = app(InventoryService::class);
            $itemInfos = $inventoryService->convertItemList(
                RefObjCommon::joinItemData($itemIds)->get()->keyBy('ID')
            );

            $itemInfo = [];
            foreach ($itemIds as $itemId) {
                $infoItem = $itemInfos->{$itemId} ?? null;
                $itemInfo[$itemId] = $infoItem ? [
                    'name' => $infoItem->Name ?? 'Unknown Item',
                    'icon' => $infoItem->AssocFileIcon128,
                    'CodeName128' => $infoItem->CodeName128 ?? '',
                ] : null;
            }

            return collect($tiers)->values()->map(function ($tier, $index) use ($itemInfo) {
                $freeItem = $itemInfo[$tier['free_item']['id']] ?? null;
                $vipItem = $itemInfo[$tier['vip_item']['id']] ?? null;

                return [
                    'id' => (int) $tier['id'],
                    'level' => $index + 1,
                    'pointsRequired' => (int) $tier['points'],
                    'freeItem' => [
                        'itemID' => (int) $tier['free_item']['id'],
                        'quantity' => (int) $tier['free_item']['qty'],
                        'name' => $freeItem['name'] ?? 'Unknown Item',
                        'icon' => $freeItem['icon'] ?? '',
                        'CodeName128' => $freeItem['CodeName128'] ?? '',
                    ],
                    'vipItem' => [
                        'itemID' => (int) $tier['vip_item']['id'],
                        'quantity' => (int) $tier['vip_item']['qty'],
                        'name' => $vipItem['name'] ?? 'Unknown Item',
                        'icon' => $vipItem['icon'] ?? '',
                        'CodeName128' => $vipItem['CodeName128'] ?? '',
                    ],
                ];
            })->all();
        });
    }

    /**
     * Find a single configured tier by its ID.
     *
     * @return array<string, mixed>|null
     */
    public static function getTierById(int $tierID): ?array
    {
        foreach (self::getAllTiers() as $tier) {
            if ($tier['id'] === $tierID) {
                return $tier;
            }
        }

        return null;
    }

    /**
     * The battle pass record for a character, or null when none exists.
     *
     * @return static|null
     */
    public static function getForChar(int $charID): ?self
    {
        return self::where('CharID', $charID)->first();
    }

    /**
     * Calculate the current level and progress percentage for a point total.
     *
     * @param  array<int, array<string, mixed>>  $tiers
     * @return array<string, int|float>
     */
    public static function getProgress(int $currentPoints, array $tiers): array
    {
        $currentLevel = 0;
        $nextLevelPoints = 0;
        $maxLevel = count($tiers);

        foreach ($tiers as $tier) {
            if ($currentPoints >= $tier['pointsRequired']) {
                $currentLevel = $tier['level'];
            } else {
                $nextLevelPoints = $tier['pointsRequired'];
                break;
            }
        }

        if ($currentLevel < $maxLevel) {
            $prevLevelPoints = $currentLevel > 0 ? $tiers[$currentLevel - 1]['pointsRequired'] : 0;
            $pointsInCurrentLevel = $currentPoints - $prevLevelPoints;
            $pointsNeededForNext = $nextLevelPoints - $prevLevelPoints;
            $progressPercent = $pointsNeededForNext > 0
                ? round(($pointsInCurrentLevel / $pointsNeededForNext) * 100, 1)
                : 100;
        } else {
            $currentLevel = $maxLevel;
            $progressPercent = 100;
        }

        return [
            'currentLevel' => $currentLevel,
            'nextLevelPoints' => $nextLevelPoints,
            'maxLevel' => $maxLevel,
            'progressPercent' => $progressPercent,
        ];
    }

    // ---------------------------------------------------------------------
    // Instance helpers
    // ---------------------------------------------------------------------

    /**
     * Claimed item IDs stored on the record as an array.
     *
     * @return array<int, string>
     */
    public function getClaimedItemsArray(): array
    {
        return $this->ClaimedItems ? explode(',', $this->ClaimedItems) : [];
    }

    /**
     * Whether the character has already claimed the given item.
     */
    public function hasClaimedItem(int $itemID): bool
    {
        return in_array((string) $itemID, $this->getClaimedItemsArray(), true);
    }

    // ---------------------------------------------------------------------
    // Private helpers
    // ---------------------------------------------------------------------

    /**
     * Fire an in-game notification to a character without breaking the action.
     */
    private static function notifyCharacter(int $charID, string $message, int $type = 1): void
    {
        if (in_array(strtolower(config('global.server.guard', 'isro')), ['isro', 'none'], true)) {
            return;
        }

        try {
            Char::findOrFail($charID)->sendNotification($message, $type);
        } catch (\Throwable $e) {
            logger()->warning('BattlePass character notification failed: '.$e->getMessage());
        }
    }
}
