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
        $OptLevel = $item->OptLevel ?? 0;
        $Variance = $item->Variance ?? 0;

        $percentage = function ($variance, $index) {
            return (int) floor(((int) ($variance / pow(32, $index)) & 0x1F) * 3.23);
        };

        $whiteInfo = new \stdClass();

        $whiteInfo->PAtack = ($item->PAttackMin_L > 0 && $item->PAttackMax_L > 0)
            ? sprintf(
                'Phy. atk. pwr. %d ~ %d (+%d%%)',
                round(($item->PAttackMin_L + $item->PAttackInc * $OptLevel) + (($item->PAttackMin_U - $item->PAttackMin_L) * $percentage($Variance, 4) / 100)),
                round(($item->PAttackMax_L + $item->PAttackInc * $OptLevel) + (($item->PAttackMax_U - $item->PAttackMax_L) * $percentage($Variance, 4) / 100)),
                $percentage($Variance, 4)
            )
            : '';

        $whiteInfo->MAtack = ($item->MAttackMin_L > 0 && $item->MAttackMax_L > 0)
            ? sprintf(
                'Mag. atk. pwr. %d ~ %d (+%d%%)',
                (int)(($item->MAttackMin_L + $item->MAttackInc * $OptLevel) + (($item->MAttackMin_U - $item->MAttackMin_L) * $percentage($Variance, 5) / 100)),
                (int)(($item->MAttackMax_L + $item->MAttackInc * $OptLevel) + (($item->MAttackMax_U - $item->MAttackMax_L) * $percentage($Variance, 5) / 100)),
                $percentage($Variance, 5)
            )
            : '';

        $whiteInfo->PDefance = ($item->PD_L > 0)
            ? sprintf(
                'Phy. def. pwr. %.1f (+%d%%)',
                round(($item->PD_L + $item->PDInc * $OptLevel) + (($item->PD_U - $item->PD_L) * $percentage($Variance, 3) / 100), 1),
                $percentage($Variance, 3)
            )
            : '';

        $whiteInfo->MDefance = ($item->MD_L > 0)
            ? sprintf(
                'Mag. def. pwr. %.1f (+%d%%)',
                round(($item->MD_L + $item->MDInc * $OptLevel) + (($item->MD_U - $item->MD_L) * $percentage($Variance, 4) / 100), 1),
                $percentage($Variance, 4)
            )
            : '';

        $whiteInfo->Durability = ($item->Dur_U > 0)
            ? sprintf(
                'Durability %d/%d (+%d%%)',
                $item->Data ?? 0,
                $item->Data ?? 0,
                $percentage($Variance, 0)
            )
            : '';

        $whiteInfo->BlockRate = ($item->BR_L > 0)
            ? sprintf(
                'Block Rate %d (+%d%%)',
                (int)(($item->BR_L) + (($item->BR_U - $item->BR_L) * $percentage($Variance, 3) / 100)),
                $percentage($Variance, 3)
            )
            : '';

        $whiteInfo->AtackDist = ($item->Range > 0)
            ? sprintf('Attack distance %.1f m', $item->Range / 10)
            : '';

        $whiteInfo->AtackRate = ($item->HR_L > 0)
            ? sprintf(
                'Attack rate %d (+%d%%)',
                (int)(($item->HR_L + $item->HRInc * $OptLevel) + (($item->HR_U - $item->HR_L) * $percentage($Variance, 3) / 100)),
                $percentage($Variance, 3)
            )
            : '';

        $whiteInfo->Critical = ($item->CHR_L > 0)
            ? sprintf(
                'Critical %d (+%d%%)',
                (int)(($item->CHR_L) + (($item->CHR_U - $item->CHR_L) * $percentage($Variance, 6) / 100)),
                $percentage($Variance, 6)
            )
            : '';

        $whiteInfo->ParryRate = ($item->ER_L > 0)
            ? sprintf(
                'Parry rate %d (+%d%%)',
                (int)(($item->ER_L + $item->ERInc * $OptLevel) + (($item->ER_U - $item->ER_L) * $percentage($Variance, 5) / 100)),
                $percentage($Variance, 5)
            )
            : '';

        $whiteInfo->PReinforceWep = ($item->PAStrMin_L > 0 && $item->PAStrMax_L > 0)
            ? sprintf(
                'Phy. reinforce %.1f ~ %.1f (+%d%%)',
                (float)(($item->PAStrMin_L) + (($item->PAStrMin_U - $item->PAStrMin_L) * $percentage($Variance, 1) / 100)) / 10,
                (float)(($item->PAStrMax_L) + (($item->PAStrMax_U - $item->PAStrMax_L) * $percentage($Variance, 1) / 100)) / 10,
                $percentage($Variance, 1)
            )
            : '';

        $whiteInfo->MReinforceWep = ($item->MAInt_Min_L > 0 && $item->MAInt_Max_L > 0)
            ? sprintf(
                'Mag. reinforce %.1f ~ %.1f (+%d%%)',
                (float)(($item->MAInt_Min_L) + (($item->MAInt_Min_U - $item->MAInt_Min_L) * $percentage($Variance, 2) / 100)) / 10,
                (float)(($item->MAInt_Max_L) + (($item->MAInt_Max_U - $item->MAInt_Max_L) * $percentage($Variance, 2) / 100)) / 10,
                $percentage($Variance, 2)
            )
            : '';

        $whiteInfo->PReinforceSet = ($item->PDStr_L > 0)
            ? sprintf(
                'Phy. reinforce %.1f (+%d%%)',
                (float)(($item->PDStr_L) + (($item->PDStr_U - $item->PDStr_L) * $percentage($Variance, 1) / 100)) / 10,
                $percentage($Variance, 1)
            )
            : '';

        $whiteInfo->MReinforceSet = ($item->MDInt_L > 0)
            ? sprintf(
                'Mag. reinforce %.1f (+%d%%)',
                (float)(($item->MDInt_L) + (($item->MDInt_U - $item->MDInt_L) * $percentage($Variance, 2) / 100)) / 10,
                $percentage($Variance, 2)
            )
            : '';

        $whiteInfo->Pabsorp = ($item->PAR_L > 0)
            ? sprintf(
                'Phy. absorption %.1f (+%d%%)',
                round(($item->PAR_L + $item->PARInc * $OptLevel) + (($item->PAR_U - $item->PAR_L) * $percentage($Variance, 0) / 100), 1),
                $percentage($Variance, 0)
            )
            : '';

        $whiteInfo->Mabsorp = ($item->MAR_L > 0)
            ? sprintf(
                'Mag. absorption %.1f (+%d%%)',
                round(($item->MAR_L + $item->MARInc * $OptLevel) + (($item->MAR_U - $item->MAR_L) * $percentage($Variance, 1) / 100), 1),
                $percentage($Variance, 1)
            )
            : '';

        return $whiteInfo;
    }
}
