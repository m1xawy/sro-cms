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
        $options = collect(config('magopt'))
            ->map(fn (array $option, int $id): array => $option + ['id' => $id]);

        $excluded = ['MATTR_PET_RESIST_FEAR', 'MATTR_PET_RESIST_SLEEP'];

        $makeOption = static fn (array $option, int $value): object => (object) [
            'id' => $option['id'],
            'code' => $option['name'],
            'name' => str_replace('%desc%', $value, $option['desc']),
            'value' => $value,
            'mLevel' => $option['mLevel'],
            'mValue' => $option['mValue'] ?? 0,
            'sortkey' => $option['sortkey'],
        ];

        $blueInfo = collect();

        $param1 = (int) ($item->MagParam1 ?? 0);
        if (config('global.server.version') !== 'vSRO') {
            if ($param1 >= 4611686018427387904) {
                $param1 -= 4611686018427387904;
            }

            $wheelCounts = [
                512 => 'MATTR_ASTRAL',
                64 => 'MATTR_LUCK',
                8 => 'MATTR_SOLID',
                1 => 'MATTR_ATHANASIA',
            ];

            foreach ($wheelCounts as $bit => $name) {
                $count = intdiv($param1, $bit);
                $param1 -= $count * $bit;

                if ($count <= 0 || $count > 6) {
                    continue;
                }

                $option = $options->firstWhere('name', $name);
                if ($option) {
                    $blueInfo->push($makeOption($option, $count));
                }
            }
        }

        for ($i = 1; $i <= (int) ($item->MagParamNum ?? 12); $i++) {
            $param = (int) ($item->{"MagParam{$i}"} ?? 0);
            if ($param <= 1) {
                continue;
            }

            if ($param === 65) {
                $blueInfo->push($makeOption([
                    'id' => 0,
                    'name' => 'MATTR_DUR',
                    'desc' => 'Repair invalid (Maximum durability 400% increase)',
                    'mLevel' => 0,
                    'mValue' => 0,
                    'sortkey' => 0,
                ], 400));
                continue;
            }

            $option = $options->get($param & 0xFFFFFFFF);
            if (! $option || in_array($option['name'], $excluded, true)) {
                continue;
            }

            $value = ($param >> 32) & 0xFFF;
            if ($option['name'] === 'MATTR_REPAIR') {
                $value--;
            }

            $blueInfo->push($makeOption($option, $value));
        }

        return $blueInfo->sortBy('sortkey')->values();
    }

    private function getWhiteInfo(object $item): object
    {
        static $notReparablePercents = null;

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

        if (
            (int) ($item->TypeID1 ?? 0) === 3 &&
            (int) ($item->TypeID2 ?? 0) === 1 &&
            (
                ((int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) ||
                in_array((int) ($item->TypeID3 ?? 0), [1, 2, 3, 9, 10, 11], true)
            )
        ) {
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
        if (
            (int) ($item->TypeID1 ?? 0) === 3 &&
            (int) ($item->TypeID2 ?? 0) === 1 &&
            (
                (int) ($item->TypeID3 ?? 0) === 6 ||
                ((int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) ||
                in_array((int) ($item->TypeID3 ?? 0), [1, 2, 3, 9, 10, 11], true)
            )
        ) {
            for ($i = 1; $i <= min(12, (int) ($item->MagParamNum ?? 12)); $i++) {
                $param = (int) ($item->{"MagParam{$i}"} ?? 0);
                if ($param <= 1) {
                    continue;
                }

                switch (config('magopt')[$param & 0xFFFFFFFF]['name'] ?? null) {
                    case 'MATTR_DUR':
                    case 'MATTR_DUR_SET':
                        $modifiers['durability'] += ($param >> 32) & 0xFFFFFFFF;
                        break;
                    case 'MATTR_DEC_MAXDUR':
                        $modifiers['durability'] -= ($param >> 32) & 0xFFFFFFFF;
                        break;
                    case 'MATTR_NOT_REPARABLE':
                        $notReparablePercents ??= DB::connection('shard')->table('dbo._RefMagicOpt')->where('MOptName128', 'MATTR_NOT_REPARABLE')->pluck('Param3', 'ID')->all();
                        $modifiers['durability'] += (int) ($notReparablePercents[$param & 0xFFFFFFFF] ?? 0);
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

        if (
            (int) ($item->TypeID1 ?? 0) === 3 &&
            (int) ($item->TypeID2 ?? 0) === 1 &&
            (
                (int) ($item->TypeID3 ?? 0) === 6 ||
                ((int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) ||
                in_array((int) ($item->TypeID3 ?? 0), [1, 2, 3, 9, 10, 11], true)
            )
        ) {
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

            if (
                self::rollFloat((float) ($item->PAStrMin_L ?? 0) / 1000.0, (float) ($item->PAStrMin_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 5 & 0x1F)) != 0.0 ||
                self::rollFloat((float) ($item->PAStrMax_L ?? 0) / 1000.0, (float) ($item->PAStrMax_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 5 & 0x1F)) != 0.0
            ) {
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

            if (
                self::rollFloat((float) ($item->MAInt_Min_L ?? 0) / 1000.0, (float) ($item->MAInt_Min_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 10 & 0x1F)) != 0.0 ||
                self::rollFloat((float) ($item->MAInt_Max_L ?? 0) / 1000.0, (float) ($item->MAInt_Max_U ?? 0) / 1000.0, (((int) ($item->Variance ?? 0)) >> 10 & 0x1F)) != 0.0
            ) {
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

        if (
            (int) ($item->TypeID1 ?? 0) === 3 &&
            (int) ($item->TypeID2 ?? 0) === 1 &&
            (
                ((int) ($item->TypeID3 ?? 0) === 4 && in_array((int) ($item->TypeID4 ?? 0), [1, 2], true)) ||
                in_array((int) ($item->TypeID3 ?? 0), [1, 2, 3, 9, 10, 11], true)
            )
        ) {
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
