<?php

namespace App\Models\SRO\Account;

use App\Models\SRO\Shard\Char;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Model;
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

    // ============================================================
    // SILK HELPERS
    // ============================================================

    /**
     * Fire an in-game notification to a character without breaking the action.
     */
    private static function notifyCharacter(int $charID, string $message, int $type = 1): void
    {
        try {
            Char::findOrFail($charID)->sendNotification($message, $type);
        } catch (\Throwable $e) {
            logger()->warning('BattlePass character notification failed: '.$e->getMessage());
        }
    }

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
    public static function getSilk(int $jid, ?int $type = null): int
    {
        $type = $type ?? self::silkType();

        if (config('global.server.version') === 'vSRO') {
            $silk = TbUser::find($jid)?->getSilk;

            return match ($type) {
                1 => (int) ($silk?->silk_gift ?? 0),
                2 => (int) ($silk?->silk_point ?? 0),
                default => (int) ($silk?->silk_own ?? 0),
            };
        }

        $silk = TbUser::find($jid)?->muUser?->getSilk;

        return match ($type) {
            1 => (int) ($silk?->Silk ?? 0),
            default => (int) ($silk?->PremiumSilk ?? 0),
        };
    }

    /**
     * Invalidate the cached silk accessors after a balance change.
     */
    public static function forgetSilkCache(int $jid): void
    {
        Cache::forget("tb_user_silk_{$jid}");
        Cache::forget("mu_user_silk_{$jid}");
    }

    // ============================================================
    // TIER DEFINITIONS (from config/ingame.php)
    // ============================================================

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

        return Cache::remember('battle_pass_tiers', config('global.cache.character_info', 3600), function () use ($tiers) {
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
            $itemInfos = $inventoryService->getItemInfoByRefItem($itemIds);

            $itemInfo = [];
            foreach ($itemIds as $itemId) {
                $infoItem = $itemInfos[$itemId] ?? null;
                $itemInfo[$itemId] = $infoItem ? [
                    'name' => $infoItem->ItemInfo->ItemName ?? 'Unknown Item',
                    'icon' => preg_replace('/\.png$/i', '', $infoItem->ImgPath),
                    'CodeName128' => $infoItem->ItemInfo->CodeName128 ?? '',
                ] : null;
            }

            return array_values(array_map(function ($tier) use ($itemInfo) {
                $freeItem = $itemInfo[$tier['free_item']['id']] ?? null;
                $vipItem = $itemInfo[$tier['vip_item']['id']] ?? null;

                return [
                    'id' => (int) $tier['id'],
                    'level' => (int) $tier['id'],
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
            }, $tiers));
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

    // ============================================================
    // RECORD HELPERS
    // ============================================================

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
     * The battle pass record for a character, creating a zeroed one when missing.
     *
     * @return static
     */
    public static function getOrCreateForChar(int $charID): self
    {
        $record = self::getForChar($charID);
        if ($record) {
            return $record;
        }

        return self::create([
            'CharID' => $charID,
            'IsPremium' => 0,
            'Points' => 0,
            'ClaimedItems' => '',
        ]);
    }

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

    // ============================================================
    // PROGRESS CALCULATION
    // ============================================================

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

    // ============================================================
    // BATTLE PASS ACTIONS
    // ============================================================

    /**
     * Claim a free or VIP reward for a tier and deliver it to the character.
     *
     * @param  string  $claimType  Either "free" or "vip".
     * @return static
     */
    public static function claimReward(int $charID, int $tierID, string $claimType, int $currentLevel): self
    {
        $targetTier = self::getTierById($tierID);

        if (! $targetTier) {
            throw new \InvalidArgumentException('Tier not found');
        }

        return DB::connection('account')->transaction(function () use ($charID, $tierID, $claimType, $currentLevel, $targetTier) {
            $record = self::where('CharID', $charID)->lockForUpdate()->first();
            if (! $record) {
                $record = self::create([
                    'CharID' => $charID,
                    'IsPremium' => 0,
                    'Points' => 0,
                    'ClaimedItems' => '',
                ]);
                $record = self::where('CharID', $charID)->lockForUpdate()->first() ?? $record;
            }

            if ($claimType === 'vip' && ! $record->IsPremium) {
                throw new \InvalidArgumentException('You need Premium Pass to claim VIP rewards!');
            }

            $itemID = ($claimType === 'vip') ? $targetTier['vipItem']['itemID'] : $targetTier['freeItem']['itemID'];
            $quantity = ($claimType === 'vip') ? $targetTier['vipItem']['quantity'] : $targetTier['freeItem']['quantity'];

            if ($record->hasClaimedItem($itemID)) {
                throw new \InvalidArgumentException('You already claimed this item!');
            }

            $level = $currentLevel;
            if ($record) {
                $level = self::getProgress($record->Points, self::getAllTiers())['currentLevel'];
            }
            if ($level < $tierID) {
                throw new \InvalidArgumentException('Not enough level to claim this item!');
            }

            $char = Char::find($charID);
            if (! $char) {
                throw new \InvalidArgumentException('Character does not exist');
            }

            $char->deliverItem($itemID, $quantity);

            $currentClaimed = $record->getClaimedItemsArray();
            $newClaimed = empty($currentClaimed)
                ? (string) $itemID
                : implode(',', $currentClaimed).','.$itemID;

            $record->update(['ClaimedItems' => $newClaimed]);

            $itemName = ($claimType === 'vip') ? $targetTier['vipItem']['name'] : $targetTier['freeItem']['name'];
            self::notifyCharacter($charID, "Claimed x{$quantity} {$itemName}", 1);

            return $record;
        });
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

        return DB::connection('account')->transaction(function () use ($charID) {
            $record = self::where('CharID', $charID)->lockForUpdate()->first();
            if (! $record) {
                $record = self::create([
                    'CharID' => $charID,
                    'IsPremium' => 0,
                    'Points' => 0,
                    'ClaimedItems' => '',
                ]);
            }

            if ($record->IsPremium) {
                throw new \InvalidArgumentException('You are already premium!');
            }

            $jid = Char::find($charID)?->JID;
            if (! $jid) {
                throw new \InvalidArgumentException('Unable to get JID for this character');
            }

            $premiumPrice = (int) config('ingame.battlepass.premium_price');
            $currentSilk = self::getSilk($jid);
            if ($currentSilk < $premiumPrice) {
                throw new \InvalidArgumentException('Insufficient Silk amount. You need '.$premiumPrice.' Silk.');
            }

            TbUser::updateSilk($jid, self::silkType(), -$premiumPrice);
            self::forgetSilkCache($jid);
            $record->update(['IsPremium' => 1]);

            self::notifyCharacter($charID, 'Premium Pass activated!', 1);

            return self::getSilk($jid);
        });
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

        $jid = Char::find($charID)?->JID;
        if (! $jid) {
            throw new \InvalidArgumentException('Unable to get JID for this character');
        }

        return DB::connection('account')->transaction(function () use ($charID, $qty, $jid) {
            $record = self::where('CharID', $charID)->lockForUpdate()->first();
            if (! $record) {
                $record = self::create([
                    'CharID' => $charID,
                    'IsPremium' => 0,
                    'Points' => 0,
                    'ClaimedItems' => '',
                ]);
            }

            $pointsPerPurchase = (int) config('ingame.battlepass.points_per_purchase');
            $silkPerPoint = (int) config('ingame.battlepass.silk_per_point');
            $totalCost = $qty * $silkPerPoint;
            $currentSilk = self::getSilk($jid);
            if ($currentSilk < $totalCost) {
                throw new \InvalidArgumentException('Insufficient Silk amount. You need '.$totalCost.' Silk.');
            }

            TbUser::updateSilk($jid, self::silkType(), -$totalCost);
            self::forgetSilkCache($jid);
            $record->increment('Points', $qty * $pointsPerPurchase);

            self::notifyCharacter($charID, "Purchased {$qty}x points for the Battle Pass!", 1);

            return self::getSilk($jid);
        });
    }

    public const MAX_ADD_POINTS = 100;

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
}
