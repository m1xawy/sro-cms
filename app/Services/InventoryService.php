<?php

namespace App\Services;

use App\Models\SRO\Account\ItemNameDesc;
use App\Models\SRO\Shard\Chest;
use App\Models\SRO\Shard\InvCOS;
use App\Models\SRO\Shard\Inventory;
use App\Models\SRO\Shard\InventoryForAvatar;
use App\Models\SRO\Shard\RefObjCommon;
use App\Models\SRO\Shard\TradeEquipInventory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InventoryService
{
    /**
     * Get inventory items for a character within a slot range.
     */
    public function getInventorySet(int $CharID, $max, $min, $not): object
    {
        $inventory = Inventory::getInventory($CharID, $max, $min, $not);
        return $this->convertItemList($inventory);
    }

    /**
     * Get avatar inventory for a character.
     */
    public function getInventoryAvatar(int $CharID): object
    {
        $inventory = InventoryForAvatar::getInventoryForAvatar($CharID);
        return $this->convertItemList($inventory);
    }

    /**
     * Get job inventory for a character.
     */
    public function getInventoryJob(int $CharID): object
    {
        $inventory = TradeEquipInventory::getInventoryForJob($CharID);
        return $this->convertItemList($inventory);
    }

    /**
     * Get storage items for a character within a slot range.
     */
    public function getStorageItems(int $UserJID, $max, $min): object
    {
        $inventory = Chest::getChest($UserJID, $max, $min);
        return $this->convertItemList($inventory);
    }

    /**
     * Get Pet items for a character within a slot range.
     */
    public function getPetItems(int $CharID, $PetID, $max, $min): object
    {
        $inventory = InvCOS::getPetItems($CharID, $PetID, $max, $min);
        return $this->convertItemList($inventory);
    }

    /**
     * Convert raw inventory or reference item rows into object format.
     */
    public function convertItemList(?object $inventory): object
    {
        $convertedItems = new \stdClass();

        if (!$inventory) {
            return $convertedItems;
        }

        $itemNames = ItemNameDesc::getItemNames(collect($inventory)->pluck('NameStrID128')->filter()->unique()->values()->all());

        foreach ($inventory as $key => $item) {
            try {
                $convertedItems->{$key} = $this->getItemInfo($item, $itemNames);
            } catch (\Throwable $e) {
                Log::error('Error processing inventory item', [
                    'item' => $item,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $convertedItems;
    }

    /**
     * Convert a single inventory or reference item row into a view-ready object.
     */
    private function getItemInfo(object $item, array $itemNames): object
    {
        return (object) [
            'ID64' => $item->ID64 ?? 0,
            'Serial64' => $item->Serial64 ?? 0,
            'CodeName128' => $item->CodeName128,
            'ReqLevelType1' => $item->ReqLevelType1,
            'ReqLevelType2' => $item->ReqLevelType2,
            'ReqLevelType3' => $item->ReqLevelType3,
            'ReqLevelType4' => $item->ReqLevelType4,
            'ReqLevel1' => $item->ReqLevel1,
            'ReqLevel2' => $item->ReqLevel2,
            'ReqLevel3' => $item->ReqLevel3,
            'ReqLevel4' => $item->ReqLevel4,
            'ItemClass' => $item->ItemClass,
            'MagParamNum' => $item->MagParamNum ?? 12,
            'MagParam1' => $item->MagParam1 ?? 0,
            'MagParam2' => $item->MagParam2 ?? 0,
            'MagParam3' => $item->MagParam3 ?? 0,
            'MagParam4' => $item->MagParam4 ?? 0,
            'MagParam5' => $item->MagParam5 ?? 0,
            'MagParam6' => $item->MagParam6 ?? 0,
            'MagParam7' => $item->MagParam7 ?? 0,
            'MagParam8' => $item->MagParam8 ?? 0,
            'MagParam9' => $item->MagParam9 ?? 0,
            'MagParam10' => $item->MagParam10 ?? 0,
            'MagParam11' => $item->MagParam11 ?? 0,
            'MagParam12' => $item->MagParam12 ?? 0,
            'MaxMagicOptCount' => $item->MaxMagicOptCount,
            'ChildItemCount' => $item->ChildItemCount,
            'Data' => $item->Data ?? 0,
            'TypeID1' => $item->TypeID1,
            'TypeID2' => $item->TypeID2,
            'TypeID3' => $item->TypeID3,
            'TypeID4' => $item->TypeID4,
            'OptLevel' => $item->OptLevel ?? 0,
            'nOptValue' => $item->nOptValue ?? 0,
            'Variance' => $item->Variance ?? 0,
            'RefItemID' => $item->RefItemID ?? $item->ID ?? 0,
            'Slot' => $item->Slot ?? $item->ID64 ?? 0,
            'AssocFileIcon128' => $this->getItemIcon($item->AssocFileIcon128),
            'AssocFileObj128' => $item->AssocFileObj128 != 'xxx' ? $item->AssocFileObj128 : null,
            'Name' => $itemNames[$item->NameStrID128] ?? $item->NameStrID128 ?? 'Unknown',
            'Desc' => config('itemdesc')[$item->DescStrID128] ?? null,
            'MaxStack' => ($item->MaxStack ?? 0) > 1 ? ($item->Data ?? 0) : 0,
            'Country' => $item->Country == 0 ? 'Chinese' : 'European',
            'Gender' => $item->ReqGender == 0 ? 'Female' : 'Male',
            'Degree' => (int) ceil($item->ItemClass / 3),
            'JobDegree' => config('item.job_degree')[$item->ItemClass] ?? null,
            'Type' => config('item.types')[$item->TypeID1][$item->TypeID2][$item->TypeID3][$item->TypeID4] ?? null,
            'Detail' => config('item.detail')[$item->Slot ?? 0] ?? null,
            'SoxType' => $this->getSoxType($item),
            'SoxName' => $this->getSoxName($item),
            'DevilMaxHP' => $this->getDevilMaxHP($item),
            'WhiteInfo' => $this->getWhiteInfo($item),
            'TimeEnd' => $this->getTimeEnd($item),
            'BlueInfo' => $this->getBlueInfo($item),
        ];
    }

    private function getItemIcon(?string $assocFile): string
    {
        $iconPath = strtolower(str_replace('\\', '/', trim((string) $assocFile)));
        $iconPath = preg_replace('/\.(ddj|dds|png)$/i', '', $iconPath);
        $iconPath = preg_replace('#^(?:sro/)?media/icon/#', '', $iconPath);
        $iconPath = preg_replace('#^icon/#', '', $iconPath);
        $iconPath = ltrim((string) $iconPath, '/');

        if ($iconPath === '' || $iconPath === 'xxx' || str_contains($iconPath, '..')) {
            return 'icon_default.ddj';
        }

        return $iconPath.'.ddj';
    }

    private function getSoxType(object $item): ?string
    {
        $config = config('item.sox_type');
        foreach ($config as $itemClass => $CodeName) {
            if ($item->ItemClass > $itemClass) {
                foreach ($CodeName as $key => $value) {
                    if (str_contains($item->CodeName128, $key)) {
                        return $value;
                    }
                }
            }
        }

        return null;
    }

    private function getSoxName(object $item): ?string
    {
        $config = config('item.sox_name');
        foreach ($config as $key => $values) {
            if (str_contains($item->CodeName128, $key)) {
                return $values[$item->Slot] ?? null;
            }
        }

        return null;
    }

    private function getDevilMaxHP(object $item): ?int
    {
        $config = config('item.devil_type');
        uksort($config, function ($a, $b) {
            return strlen($b) - strlen($a);
        });

        foreach ($config as $key => $value) {
            if (str_contains($item->CodeName128, $key)) {
                return $value;
            }
        }

        return 0;
    }

    public function getTimeEnd(object $item): string
    {
        $data = (int) ($item->Data ?? 0);

        if ($data === 0) {
            return '28Day';
        }

        if (time() > $data) {
            return 'Awaken period is over';
        }

        $difference = $data - time();
        $days = intdiv($difference, 3600 * 24);
        $difference %= 3600 * 24;
        $hours = intdiv($difference, 3600);
        $difference %= 3600;
        $minutes = intdiv($difference, 60);
        $seconds = $difference % 60;

        return sprintf('%dDay %02dHour %02dMinute', $days, $hours, $minutes);
    }

    private function getBlueInfo(object $item): Collection
    {
        if ((int) ($item->TypeID1 ?? 0) !== 3 || (int) ($item->TypeID2 ?? 0) !== 1) {
            return collect();
        }

        $blueInfo = collect();
        $options = self::magicOptions();
        $config = self::magicOptionConfig();
        $start = 1;

        if (config('global.server.version') !== 'vSRO' && (int) ($item->MagParam1 ?? 0) >= 4611686018427387904) {
            $blueInfo = self::getWheelInfo($item, $config);
            $start = 2;
        }

        $class = intdiv((int) ($item->ItemClass ?? 0) - 1, 3) + 1;

        for ($i = $start; $i <= min(12, (int) ($item->MagParamNum ?? 12)); $i++) {
            $param = (int) ($item->{"MagParam{$i}"} ?? 0);
            if ($param <= 1) {
                continue;
            }

            $row = self::getMagicOptionRow($item, $param, $class, $options, $config);
            if ($row) {
                $blueInfo->push($row);
            }
        }

        return $blueInfo->sortBy('sortkey')->values();
    }

    private static function getWheelInfo(object $item, array $config): Collection
    {
        $blueInfo = collect();
        $param = (int) ($item->MagParam1 ?? 0) - 4611686018427387904;

        foreach ([512 => 'MATTR_ASTRAL', 64 => 'MATTR_LUCK', 8 => 'MATTR_SOLID', 1 => 'MATTR_ATHANASIA'] as $bit => $name) {
            $count = intdiv($param, $bit);
            $param -= $count * $bit;
            $option = $config[$name] ?? null;

            if ($count > 0 && $count <= 6 && $option) {
                $blueInfo->push(self::blueOption([
                    'code' => $name,
                    'name' => str_replace('%desc%', $count, $option['desc']),
                    'value' => $count,
                    'mLevel' => (int) $option['mLevel'],
                    'sortkey' => (int) $option['sortkey'],
                ]));
            }
        }

        return $blueInfo;
    }

    private static function getMagicOptionRow(object $item, int $param, int $class, array $options, array $config): ?object
    {
        $id = $param & 0xFFFFFFFF;
        $value = ($param >> 32) & 0xFFFFFFFF;
        $option = $options['id'][$id] ?? null;
        if (! $option) {
            return null;
        }

        $name = $option->MOptName128;
        if (! str_contains((string) $option->AttrType, '+')) {
            return self::getNegativeMagicOptionRow($item, $option, $value, $config);
        }

        if (! self::magicOptionSupported($item, $name)) {
            return null;
        }

        $display = self::magicOptionDisplay($config, $name);
        if (! $display) {
            return null;
        }

        $rangeOption = (int) $option->MLevel === $class
            ? $option
            : ($options['level'][$name.'|'.$class] ?? null);
        if (! $rangeOption) {
            return null;
        }

        [$min, $max] = self::magicOptionRange($rangeOption);
        if ($value === 0 && in_array($name, ['MATTR_STR', 'MATTR_STR_SET', 'MATTR_INT', 'MATTR_INT_SET', 'MATTR_STR_AVATAR', 'MATTR_INT_AVATAR'], true)) {
            $value = (int) $option->MLevel;
        }
        if (in_array($name, ['MATTR_STR_3JOB', 'MATTR_INT_3JOB'], true)) {
            $value = ((int) $option->Param2 >> 16) & 0xFFFF;
        }
        if ($name === 'MATTR_REPAIR') {
            $value = $value > 1 ? $value - 1 : 0;
        }

        return self::blueOption([
            'id' => $id,
            'code' => $name,
            'name' => str_replace('%desc%', $value, $display['desc']),
            'value' => $value,
            'mLevel' => (int) $option->MLevel,
            'mValue' => $max,
            'sortkey' => (int) $display['sortkey'],
            'percent' => self::magicOptionShowsPercent($item, $name)
                ? self::magicOptionPercent($value, $min, $max)
                : null,
        ]);
    }

    private static function getNegativeMagicOptionRow(object $item, object $option, int $value, array $config): ?object
    {
        $name = $option->MOptName128;

        if ($name === 'MATTR_DEC_MAXDUR') {
            if (in_array((int) ($item->TypeID3 ?? 0), [5, 12], true)) {
                return null;
            }

            $display = self::magicOptionDisplay($config, $name);
            if (! $display) {
                return null;
            }

            return self::blueOption([
                'id' => (int) $option->ID,
                'code' => $name,
                'name' => str_replace('%desc%', $value, $display['desc']),
                'value' => $value,
                'mLevel' => (int) $option->MLevel,
                'sortkey' => (int) $display['sortkey'],
            ]);
        }

        if ($name === 'MATTR_NOT_REPARABLE') {
            return self::blueOption([
                'id' => (int) $option->ID,
                'code' => $name,
                'name' => sprintf('Repair invalid (Maximum durability %d%% increase)', (int) $option->Param3),
                'value' => (int) $option->Param3,
                'mLevel' => (int) $option->MLevel,
            ]);
        }

        return null;
    }

    private static function blueOption(array $values): object
    {
        return (object) ($values + [
            'id' => 0,
            'code' => '',
            'name' => '',
            'value' => 0,
            'mLevel' => 0,
            'mValue' => 0,
            'sortkey' => 0,
            'percent' => null,
        ]);
    }

    private static function magicOptions(): array
    {
        static $options = null;

        if ($options === null) {
            $options = ['id' => [], 'level' => []];
            foreach (DB::connection('shard')->table('dbo._RefMagicOpt')->orderBy('ID')->get() as $option) {
                $options['id'][(int) $option->ID] = $option;
                $options['level'][$option->MOptName128.'|'.(int) $option->MLevel] ??= $option;
            }
        }

        return $options;
    }

    private static function magicOptionConfig(): array
    {
        static $config = null;

        if ($config === null) {
            $byId = config('magopt');
            ksort($byId);
            $config = [];
            foreach ($byId as $option) {
                $config[$option['name']] ??= $option;
            }
        }

        return $config;
    }

    private static function magicOptionSupported(object $item, string $name): bool
    {
        static $options = [
            'MATTR_APE', 'MATTR_ASTRAL', 'MATTR_ATHANASIA', 'MATTR_BLOCKRATE', 'MATTR_CRITICAL',
            'MATTR_DUR', 'MATTR_DUR_SET', 'MATTR_ER', 'MATTR_ER_SET', 'MATTR_EVADE_BLOCK',
            'MATTR_EVADE_CRITICAL', 'MATTR_HP', 'MATTR_HP_SET', 'MATTR_HR', 'MATTR_INT',
            'MATTR_INT_3JOB', 'MATTR_INT_AVATAR', 'MATTR_INT_SET', 'MATTR_LUCK', 'MATTR_LUCK_SET',
            'MATTR_MP', 'MATTR_MP_SET', 'MATTR_NASRUN_BLOCKRATE', 'MATTR_NASRUN_HPNA',
            'MATTR_NASRUN_MPNA', 'MATTR_NASRUN_UMDU', 'MATTR_REGENHPMP', 'MATTR_REINFORCE_ITEM',
            'MATTR_REPAIR', 'MATTR_RESIST_BURN', 'MATTR_RESIST_CSMP', 'MATTR_RESIST_DISEASE',
            'MATTR_RESIST_ESHOCK', 'MATTR_RESIST_FEAR', 'MATTR_RESIST_FROSTBITE',
            'MATTR_RESIST_POISON', 'MATTR_RESIST_SLEEP', 'MATTR_RESIST_STUN',
            'MATTR_RESIST_ZOMBIE', 'MATTR_SOLID', 'MATTR_STR', 'MATTR_STR_3JOB',
            'MATTR_STR_AVATAR', 'MATTR_STR_SET',
        ];
        static $avatar = [
            'MATTR_AVATAR_STR', 'MATTR_AVATAR_INT', 'MATTR_AVATAR_STR_2', 'MATTR_AVATAR_INT_2',
            'MATTR_AVATAR_STR_3', 'MATTR_AVATAR_INT_3', 'MATTR_AVATAR_STR_4', 'MATTR_AVATAR_INT_4',
            'MATTR_AVATAR_ER', 'MATTR_AVATAR_MP', 'MATTR_AVATAR_HP', 'MATTR_AVATAR_HR',
            'MATTR_AVATAR_DRUA', 'MATTR_AVATAR_DARA', 'MATTR_AVATAR_MDIA', 'MATTR_AVATAR_MDIA_2',
            'MATTR_AVATAR_MDIA_3', 'MATTR_AVATAR_MDIA_4', 'MATTR_AVATAR_HPRG', 'MATTR_AVATAR_MPRG',
            'MATTR_AVATAR_LUCK', 'MATTR_AVATAR_LUCK_2', 'MATTR_AVATAR_LUCK_3', 'MATTR_AVATAR_LUCK_4',
            'MATTR_APE', 'MATTR_REINFORCE_ITEM_SET', 'MATTR_RESIST_ALL_SET',
        ];

        if (in_array($name, $options, true)) {
            return true;
        }

        return (int) ($item->TypeID3 ?? 0) === 13 && in_array($name, $avatar, true);
    }

    private static function magicOptionDisplay(array $config, string $name): ?array
    {
        return $config[$name] ?? null;
    }

    private static function magicOptionRange(object $option): array
    {
        $params = [(int) $option->Param2, (int) $option->Param3, (int) $option->Param4];
        $min = ($params[0] >> 16) & 0xFFFF;
        $max = 0;

        foreach ($params as $param) {
            $high = ($param >> 16) & 0xFFFF;
            if ($high === 0) {
                break;
            }

            $max = $high;
            $low = $param & 0xFFFF;
            if ($low === 0) {
                break;
            }

            $max = $low;
        }

        return [$min, $max];
    }

    private static function magicOptionPercent(int $value, int $min, int $max): int
    {
        return $max === $min ? 0 : max(0, (int) (($value - $min) / ($max - $min) * 100));
    }

    private static function magicOptionShowsPercent(object $item, string $name): bool
    {
        if (! in_array($name, [
            'MATTR_STR', 'MATTR_STR_SET',
            'MATTR_INT', 'MATTR_INT_SET',
            'MATTR_RESIST_FROSTBITE', 'MATTR_RESIST_ESHOCK', 'MATTR_RESIST_BURN',
            'MATTR_RESIST_POISON', 'MATTR_RESIST_ZOMBIE',
            'MATTR_DUR', 'MATTR_DUR_SET',
            'MATTR_HR',
            'MATTR_EVADE_BLOCK', 'MATTR_EVADE_CRITICAL',
            'MATTR_ER', 'MATTR_ER_SET',
            'MATTR_HP', 'MATTR_HP_SET',
            'MATTR_MP', 'MATTR_MP_SET',
            'MATTR_CRITICAL', 'MATTR_BLOCKRATE',
            'MATTR_RESIST_STUN', 'MATTR_REGENHPMP',
            'MATTR_RESIST_CSMP', 'MATTR_RESIST_DISEASE', 'MATTR_RESIST_SLEEP', 'MATTR_RESIST_FEAR',
            'MATTR_NASRUN_UMDU', 'MATTR_NASRUN_BLOCKRATE',
        ], true)) {
            return false;
        }

        return $name === 'MATTR_NASRUN_UMDU' || ! in_array((int) ($item->TypeID3 ?? 0), [7, 13, 14], true);
    }

    private function getWhiteInfo(object $item): object
    {
        $whiteInfo = new \stdClass();

        if ((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && (int) ($item->TypeID3 ?? 0) === 6) {
            if (self::rollIntPlus((int) ($item->PAttackMax_L ?? 0), (int) ($item->PAttackMax_U ?? 0), (((int) ($item->Variance ?? 0)) >> 20 & 0x1F), (float) ($item->PAttackInc ?? 0), (int) ($item->OptLevel ?? 0)) != 0) {
                $whiteInfo->PAtack = sprintf(
                    'Phy. atk. pwr. %d ~ %d (+%d%%)',
                    self::rollIntPlus((int) ($item->PAttackMin_L ?? 0), (int) ($item->PAttackMin_U ?? 0), (((int) ($item->Variance ?? 0)) >> 20 & 0x1F), (float) ($item->PAttackInc ?? 0), (int) ($item->OptLevel ?? 0)),
                    self::rollIntPlus((int) ($item->PAttackMax_L ?? 0), (int) ($item->PAttackMax_U ?? 0), (((int) ($item->Variance ?? 0)) >> 20 & 0x1F), (float) ($item->PAttackInc ?? 0), (int) ($item->OptLevel ?? 0)),
                    self::meanPercent(
                        self::rangeRatio(
                            (float) (self::rollIntPlus((int) ($item->PAttackMin_L ?? 0), (int) ($item->PAttackMin_U ?? 0), (((int) ($item->Variance ?? 0)) >> 20 & 0x1F), (float) ($item->PAttackInc ?? 0), (int) ($item->OptLevel ?? 0)) - (int) ((float) ($item->PAttackInc ?? 0) * (double) (int) ($item->OptLevel ?? 0))),
                            (float) (int) ($item->PAttackMin_L ?? 0),
                            (float) (int) ($item->PAttackMin_U ?? 0)
                        ),
                        self::rangeRatio(
                            (float) (self::rollIntPlus((int) ($item->PAttackMax_L ?? 0), (int) ($item->PAttackMax_U ?? 0), (((int) ($item->Variance ?? 0)) >> 20 & 0x1F), (float) ($item->PAttackInc ?? 0), (int) ($item->OptLevel ?? 0)) - (int) ((float) ($item->PAttackInc ?? 0) * (double) (int) ($item->OptLevel ?? 0))),
                            (float) (int) ($item->PAttackMax_L ?? 0),
                            (float) (int) ($item->PAttackMax_U ?? 0)
                        )
                    )
                );
            }

            if (self::rollIntPlus((int) ($item->MAttackMax_L ?? 0), (int) ($item->MAttackMax_U ?? 0), (((int) ($item->Variance ?? 0)) >> 25 & 0x1F), (float) ($item->MAttackInc ?? 0), (int) ($item->OptLevel ?? 0)) != 0) {
                $whiteInfo->MAtack = sprintf(
                    'Mag. atk. pwr. %d ~ %d (+%d%%)',
                    self::rollIntPlus((int) ($item->MAttackMin_L ?? 0), (int) ($item->MAttackMin_U ?? 0), (((int) ($item->Variance ?? 0)) >> 25 & 0x1F), (float) ($item->MAttackInc ?? 0), (int) ($item->OptLevel ?? 0)),
                    self::rollIntPlus((int) ($item->MAttackMax_L ?? 0), (int) ($item->MAttackMax_U ?? 0), (((int) ($item->Variance ?? 0)) >> 25 & 0x1F), (float) ($item->MAttackInc ?? 0), (int) ($item->OptLevel ?? 0)),
                    self::meanPercent(
                        self::rangeRatio(
                            (float) (self::rollIntPlus((int) ($item->MAttackMin_L ?? 0), (int) ($item->MAttackMin_U ?? 0), (((int) ($item->Variance ?? 0)) >> 25 & 0x1F), (float) ($item->MAttackInc ?? 0), (int) ($item->OptLevel ?? 0)) - (int) ((float) ($item->MAttackInc ?? 0) * (double) (int) ($item->OptLevel ?? 0))),
                            (float) (int) ($item->MAttackMin_L ?? 0),
                            (float) (int) ($item->MAttackMin_U ?? 0)
                        ),
                        self::rangeRatio(
                            (float) (self::rollIntPlus((int) ($item->MAttackMax_L ?? 0), (int) ($item->MAttackMax_U ?? 0), (((int) ($item->Variance ?? 0)) >> 25 & 0x1F), (float) ($item->MAttackInc ?? 0), (int) ($item->OptLevel ?? 0)) - (int) ((float) ($item->MAttackInc ?? 0) * (double) (int) ($item->OptLevel ?? 0))),
                            (float) (int) ($item->MAttackMax_L ?? 0),
                            (float) (int) ($item->MAttackMax_U ?? 0)
                        )
                    )
                );
            }
        }

        if ((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && (((int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) || in_array((int) ($item->TypeID3 ?? 0), [1, 2, 3, 9, 10, 11], true))) {
            if (self::rollFloatPlus((float) ($item->PD_L ?? 0), (float) ($item->PD_U ?? 0), (((int) ($item->Variance ?? 0)) >> (5 * (((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && (int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) ? 4 : 3)) & 0x1F), (float) ($item->PDInc ?? 0), (int) ($item->OptLevel ?? 0)) > 0.0) {
                $whiteInfo->PDefance = sprintf(
                    'Phy. def. pwr. %.1f (+%d%%)',
                    self::rollFloatPlus((float) ($item->PD_L ?? 0), (float) ($item->PD_U ?? 0), (((int) ($item->Variance ?? 0)) >> (5 * (((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && (int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) ? 4 : 3)) & 0x1F), (float) ($item->PDInc ?? 0), (int) ($item->OptLevel ?? 0)),
                    self::rangePercent(
                        self::rollFloatPlus((float) ($item->PD_L ?? 0), (float) ($item->PD_U ?? 0), (((int) ($item->Variance ?? 0)) >> (5 * (((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && (int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) ? 4 : 3)) & 0x1F), (float) ($item->PDInc ?? 0), (int) ($item->OptLevel ?? 0)) - (float) ($item->PDInc ?? 0) * (double) (int) ($item->OptLevel ?? 0),
                        (float) ($item->PD_L ?? 0),
                        (float) ($item->PD_U ?? 0)
                    )
                );
            }

            if (self::rollFloatPlus((float) ($item->MD_L ?? 0), (float) ($item->MD_U ?? 0), (((int) ($item->Variance ?? 0)) >> (5 * (((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && (int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) ? 5 : 4)) & 0x1F), (float) ($item->MDInc ?? 0), (int) ($item->OptLevel ?? 0)) != 0.0) {
                $whiteInfo->MDefance = sprintf(
                    'Mag. def. pwr. %.1f (+%d%%)',
                    self::rollFloatPlus((float) ($item->MD_L ?? 0), (float) ($item->MD_U ?? 0), (((int) ($item->Variance ?? 0)) >> (5 * (((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && (int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) ? 5 : 4)) & 0x1F), (float) ($item->MDInc ?? 0), (int) ($item->OptLevel ?? 0)),
                    self::rangePercent(
                        self::rollFloatPlus((float) ($item->MD_L ?? 0), (float) ($item->MD_U ?? 0), (((int) ($item->Variance ?? 0)) >> (5 * (((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && (int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) ? 5 : 4)) & 0x1F), (float) ($item->MDInc ?? 0), (int) ($item->OptLevel ?? 0)) - (float) ($item->MDInc ?? 0) * (double) (int) ($item->OptLevel ?? 0),
                        (float) ($item->MD_L ?? 0),
                        (float) ($item->MD_U ?? 0)
                    )
                );
            }
        }

        if ((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && in_array((int) ($item->TypeID3 ?? 0), [5, 12], true)) {
            if (self::rollFloatPlus((float) ($item->PAR_L ?? 0), (float) ($item->PAR_U ?? 0), (((int) ($item->Variance ?? 0)) & 0x1F), (float) ($item->PARInc ?? 0), (int) ($item->OptLevel ?? 0)) != 0.0) {
                $whiteInfo->Pabsorp = sprintf(
                    'Phy. absorption %.1f (+%d%%)',
                    self::rollFloatPlus((float) ($item->PAR_L ?? 0), (float) ($item->PAR_U ?? 0), (((int) ($item->Variance ?? 0)) & 0x1F), (float) ($item->PARInc ?? 0), (int) ($item->OptLevel ?? 0)),
                    self::rangePercent(
                        self::rollFloatPlus((float) ($item->PAR_L ?? 0), (float) ($item->PAR_U ?? 0), (((int) ($item->Variance ?? 0)) & 0x1F), (float) ($item->PARInc ?? 0), (int) ($item->OptLevel ?? 0)) - (float) ($item->PARInc ?? 0) * (double) (int) ($item->OptLevel ?? 0),
                        (float) ($item->PAR_L ?? 0),
                        (float) ($item->PAR_U ?? 0)
                    )
                );
            }

            if (self::rollFloatPlus((float) ($item->MAR_L ?? 0), (float) ($item->MAR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 5 & 0x1F), (float) ($item->MARInc ?? 0), (int) ($item->OptLevel ?? 0)) != 0.0) {
                $whiteInfo->Mabsorp = sprintf(
                    'Mag. absorption %.1f (+%d%%)',
                    self::rollFloatPlus((float) ($item->MAR_L ?? 0), (float) ($item->MAR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 5 & 0x1F), (float) ($item->MARInc ?? 0), (int) ($item->OptLevel ?? 0)),
                    self::rangePercent(
                        self::rollFloatPlus((float) ($item->MAR_L ?? 0), (float) ($item->MAR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 5 & 0x1F), (float) ($item->MARInc ?? 0), (int) ($item->OptLevel ?? 0)) - (float) ($item->MARInc ?? 0) * (double) (int) ($item->OptLevel ?? 0),
                        (float) ($item->MAR_L ?? 0),
                        (float) ($item->MAR_U ?? 0)
                    )
                );
            }
        }

        $modifiers = ['durability' => 0, 'hitRate' => 0, 'parry' => 0];
        if ((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && ((int) ($item->TypeID3 ?? 0) === 6 || ((int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) || in_array((int) ($item->TypeID3 ?? 0), [1, 2, 3, 9, 10, 11], true))) {
            $magicOptions = self::magicOptions()['id'];

            for ($i = 1; $i <= min(12, (int) ($item->MagParamNum ?? 12)); $i++) {
                $param = (int) ($item->{"MagParam{$i}"} ?? 0);
                if ($param <= 1) {
                    continue;
                }

                $option = $magicOptions[$param & 0xFFFFFFFF] ?? null;

                switch ($option->MOptName128 ?? null) {
                    case 'MATTR_DUR':
                    case 'MATTR_DUR_SET':
                        $modifiers['durability'] += ($param >> 32) & 0xFFFFFFFF;
                        break;
                    case 'MATTR_DEC_MAXDUR':
                        $modifiers['durability'] -= ($param >> 32) & 0xFFFFFFFF;
                        break;
                    case 'MATTR_NOT_REPARABLE':
                        $modifiers['durability'] += (int) ($option->Param3 ?? 0);
                        break;
                    case 'MATTR_HR':
                        $modifiers['hitRate'] += ($param >> 32) & 0xFFFFFFFF;
                        break;
                    case 'MATTR_ER':
                    case 'MATTR_ER_SET':
                        $modifiers['parry'] += ($param >> 32) & 0xFFFFFFFF;
                        break;
                }
            }
        }

        if ((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && ((int) ($item->TypeID3 ?? 0) === 6 || ((int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) || in_array((int) ($item->TypeID3 ?? 0), [1, 2, 3, 9, 10, 11], true))) {
            $durability = self::rollInt((int) ($item->Dur_L ?? 0), (int) ($item->Dur_U ?? 0), (((int) ($item->Variance ?? 0)) & 0x1F));
            if ($modifiers['durability'] !== 0) {
                $durability = self::applyPercent($durability, $modifiers['durability']);
            }
            if ($durability !== 0) {
                // Client divides the roll byte by 0.31f, so the max roll shows 99%.
                $whiteInfo->Durability = sprintf('Durability %d/%d (+%d%%)', (int) ($item->Data ?? $durability), $durability, (int) ((((int) ($item->Variance ?? 0)) & 0x1F) / 0.3100000023841858));
            }
        }

        if ((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && (int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) {
            if (self::rollInt((int) ($item->BR_L ?? 0), (int) ($item->BR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 15 & 0x1F)) != 0) {
                $whiteInfo->BlockRate = sprintf(
                    'Block Rate %d (+%d%%)',
                    self::rollInt((int) ($item->BR_L ?? 0), (int) ($item->BR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 15 & 0x1F)),
                    self::rangePercent(
                        (float) self::rollInt((int) ($item->BR_L ?? 0), (int) ($item->BR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 15 & 0x1F)),
                        (float) (int) ($item->BR_L ?? 0),
                        (float) (int) ($item->BR_U ?? 0)
                    )
                );
            }
        }

        if ((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && (int) ($item->TypeID3 ?? 0) === 6 && (int) ($item->Range ?? 0) !== 0) {
            $whiteInfo->AtackDist = sprintf('Attack distance %.1f m', (int) ($item->Range ?? 0) / 10.0);
        }

        if ((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && (int) ($item->TypeID3 ?? 0) === 6) {
            if (self::rollIntPlus((int) ($item->HR_L ?? 0), (int) ($item->HR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 15 & 0x1F), (float) ($item->HRInc ?? 0), (int) ($item->OptLevel ?? 0)) != 0) {
                $whiteInfo->AtackRate = sprintf(
                    'Attack rate %d (+%d%%)',
                    $modifiers['hitRate'] !== 0
                        ? self::applyPercent(self::rollIntPlus((int) ($item->HR_L ?? 0), (int) ($item->HR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 15 & 0x1F), (float) ($item->HRInc ?? 0), (int) ($item->OptLevel ?? 0)), $modifiers['hitRate'])
                        : self::rollIntPlus((int) ($item->HR_L ?? 0), (int) ($item->HR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 15 & 0x1F), (float) ($item->HRInc ?? 0), (int) ($item->OptLevel ?? 0)),
                    self::rangePercent(
                        (float) self::rollIntPlus((int) ($item->HR_L ?? 0), (int) ($item->HR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 15 & 0x1F), (float) ($item->HRInc ?? 0), (int) ($item->OptLevel ?? 0)),
                        (float) (int) ($item->HR_L ?? 0),
                        (float) (int) ($item->HR_U ?? 0)
                    )
                );
            }

            if (self::rollInt((int) ($item->CHR_L ?? 0), (int) ($item->CHR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 30 & 0x1F)) != 0) {
                $whiteInfo->Critical = sprintf(
                    'Critical %d (+%d%%)',
                    self::rollInt((int) ($item->CHR_L ?? 0), (int) ($item->CHR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 30 & 0x1F)),
                    self::rangePercent(
                        (float) self::rollInt((int) ($item->CHR_L ?? 0), (int) ($item->CHR_U ?? 0), (((int) ($item->Variance ?? 0)) >> 30 & 0x1F)),
                        (float) (int) ($item->CHR_L ?? 0),
                        (float) (int) ($item->CHR_U ?? 0)
                    )
                );
            }

            if (self::rollFloat((float) ($item->PAStrMin_L ?? 0) / 1000.0, (float) ($item->PAStrMin_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 5 & 0x1F)) != 0.0 || self::rollFloat((float) ($item->PAStrMax_L ?? 0) / 1000.0, (float) ($item->PAStrMax_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 5 & 0x1F)) != 0.0) {
                $whiteInfo->PReinforceWep = sprintf(
                    'Phy. reinforce %.1f ~ %.1f (+%d%%)',
                    self::rollFloat((float) ($item->PAStrMin_L ?? 0) / 1000.0, (float) ($item->PAStrMin_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 5 & 0x1F)) * 100.0,
                    self::rollFloat((float) ($item->PAStrMax_L ?? 0) / 1000.0, (float) ($item->PAStrMax_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 5 & 0x1F)) * 100.0,
                    self::meanPercent(
                        self::rangeRatio(
                            self::rollFloat((float) ($item->PAStrMin_L ?? 0) / 1000.0, (float) ($item->PAStrMin_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 5 & 0x1F)),
                            (float) ($item->PAStrMin_L ?? 0) / 1000.0,
                            (float) ($item->PAStrMin_U ?? 0) / 1000.0
                        ),
                        self::rangeRatio(
                            self::rollFloat((float) ($item->PAStrMax_L ?? 0) / 1000.0, (float) ($item->PAStrMax_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 5 & 0x1F)),
                            (float) ($item->PAStrMax_L ?? 0) / 1000.0,
                            (float) ($item->PAStrMax_U ?? 0) / 1000.0
                        )
                    )
                );
            }

            if (self::rollFloat((float) ($item->MAInt_Min_L ?? 0) / 1000.0, (float) ($item->MAInt_Min_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 10 & 0x1F)) != 0.0 || self::rollFloat((float) ($item->MAInt_Max_L ?? 0) / 1000.0, (float) ($item->MAInt_Max_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 10 & 0x1F)) != 0.0) {
                $whiteInfo->MReinforceWep = sprintf(
                    'Mag. reinforce %.1f ~ %.1f (+%d%%)',
                    self::rollFloat((float) ($item->MAInt_Min_L ?? 0) / 1000.0, (float) ($item->MAInt_Min_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 10 & 0x1F)) * 100.0,
                    self::rollFloat((float) ($item->MAInt_Max_L ?? 0) / 1000.0, (float) ($item->MAInt_Max_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 10 & 0x1F)) * 100.0,
                    self::meanPercent(
                        self::rangeRatio(
                            self::rollFloat((float) ($item->MAInt_Min_L ?? 0) / 1000.0, (float) ($item->MAInt_Min_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 10 & 0x1F)),
                            (float) ($item->MAInt_Min_L ?? 0) / 1000.0,
                            (float) ($item->MAInt_Min_U ?? 0) / 1000.0
                        ),
                        self::rangeRatio(
                            self::rollFloat((float) ($item->MAInt_Max_L ?? 0) / 1000.0, (float) ($item->MAInt_Max_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 10 & 0x1F)),
                            (float) ($item->MAInt_Max_L ?? 0) / 1000.0,
                            (float) ($item->MAInt_Max_U ?? 0) / 1000.0
                        )
                    )
                );
            }
        }

        if ((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && in_array((int) ($item->TypeID3 ?? 0), [1, 2, 3, 9, 10, 11], true)) {
            if (self::rollIntPlus((int) ($item->ER_L ?? 0), (int) ($item->ER_U ?? 0), (((int) ($item->Variance ?? 0)) >> 25 & 0x1F), (float) ($item->ERInc ?? 0), (int) ($item->OptLevel ?? 0)) != 0) {
                $whiteInfo->ParryRate = sprintf(
                    'Parry rate %d (+%d%%)',
                    $modifiers['parry'] !== 0
                        ? self::applyPercent(self::rollIntPlus((int) ($item->ER_L ?? 0), (int) ($item->ER_U ?? 0), (((int) ($item->Variance ?? 0)) >> 25 & 0x1F), (float) ($item->ERInc ?? 0), (int) ($item->OptLevel ?? 0)), $modifiers['parry'])
                        : self::rollIntPlus((int) ($item->ER_L ?? 0), (int) ($item->ER_U ?? 0), (((int) ($item->Variance ?? 0)) >> 25 & 0x1F), (float) ($item->ERInc ?? 0), (int) ($item->OptLevel ?? 0)),
                    self::rangePercent(
                        (float) self::rollIntPlus((int) ($item->ER_L ?? 0), (int) ($item->ER_U ?? 0), (((int) ($item->Variance ?? 0)) >> 25 & 0x1F), (float) ($item->ERInc ?? 0), (int) ($item->OptLevel ?? 0)),
                        (float) (int) ($item->ER_L ?? 0),
                        (float) (int) ($item->ER_U ?? 0)
                    )
                );
            }
        }

        if ((int) ($item->TypeID1 ?? 0) === 3 && (int) ($item->TypeID2 ?? 0) === 1 && (((int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) || in_array((int) ($item->TypeID3 ?? 0), [1, 2, 3, 9, 10, 11], true))) {
            if (self::rollFloat((float) ($item->PDStr_L ?? 0) / 1000.0, (float) ($item->PDStr_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 5 & 0x1F)) != 0.0) {
                $whiteInfo->PReinforceSet = sprintf(
                    'Phy. reinforce %.1f (+%d%%)',
                    self::rollFloat((float) ($item->PDStr_L ?? 0) / 1000.0, (float) ($item->PDStr_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 5 & 0x1F)) * 100.0,
                    self::rangePercent(
                        self::rollFloat((float) ($item->PDStr_L ?? 0) / 1000.0, (float) ($item->PDStr_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 5 & 0x1F)),
                        (float) ($item->PDStr_L ?? 0) / 1000.0,
                        (float) ($item->PDStr_U ?? 0) / 1000.0
                    )
                );
            }

            if (self::rollFloat((float) ($item->MDInt_L ?? 0) / 1000.0, (float) ($item->MDInt_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 10 & 0x1F)) != 0.0) {
                $whiteInfo->MReinforceSet = sprintf(
                    'Mag. reinforce %.1f (+%d%%)',
                    self::rollFloat((float) ($item->MDInt_L ?? 0) / 1000.0, (float) ($item->MDInt_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 10 & 0x1F)) * 100.0,
                    self::rangePercent(
                        self::rollFloat((float) ($item->MDInt_L ?? 0) / 1000.0, (float) ($item->MDInt_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 10 & 0x1F)),
                        (float) ($item->MDInt_L ?? 0) / 1000.0,
                        (float) ($item->MDInt_U ?? 0) / 1000.0
                    )
                );
            }
        }

        return $whiteInfo;
    }

    private static function rollInt(int $min, int $max, int $roll): int
    {
        return (int) (($max - $min) * ($roll / 31.0) + $min);
    }

    private static function rollIntPlus(int $min, int $max, int $roll, float $perPlus, int $plus): int
    {
        $bonus = (int) ($perPlus * (double) $plus);

        return (int) (($max - $min) * ($roll / 31.0) + $min + (double) $bonus);
    }

    private static function rollFloat(float $min, float $max, int $roll): float
    {
        return ($max - $min) * ($roll / 31.0) + $min;
    }

    private static function rollFloatPlus(float $min, float $max, int $roll, float $perPlus, int $plus): float
    {
        return (float) (($max - $min) * ($roll / 31.0) + $min + $perPlus * (double) $plus);
    }

    private static function applyPercent(int $base, int $percent): int
    {
        $result = $base + (int) ((double) $percent / 100.0 * (double) $base);

        return $result < 1 ? 1 : $result;
    }

    private static function rangeRatio(float $value, float $low, float $high): float
    {
        return $high - $low == 0.0 ? 1.0 : ($value - $low) / ($high - $low);
    }

    private static function rangePercent(float $value, float $low, float $high): int
    {
        return $high - $low == 0.0 ? 100 : (int) (($value - $low) / ($high - $low) * 100.0);
    }

    private static function meanPercent(float $ratio1, float $ratio2): int
    {
        return (int) (($ratio2 + $ratio1) * 0.5 * 100.0);
    }
}
