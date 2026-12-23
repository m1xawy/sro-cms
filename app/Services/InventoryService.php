<?php

namespace App\Services;

use App\Models\SRO\Shard\Chest;
use App\Models\SRO\Shard\InvCOS;
use App\Models\SRO\Shard\Inventory;
use App\Models\SRO\Shard\InventoryForAvatar;
use App\Models\SRO\Shard\RefAbilityByItemOptLevel;
use App\Models\SRO\Shard\RefMagicOpt;
use App\Models\SRO\Shard\RefMagicOptByItemOptLevel;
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

        $nameIds = collect($inventory)->pluck('NameStrID128')->filter()->unique()->values()->all();
        $descIds = collect($inventory)->pluck('DescStrID128')->filter()->unique()->values()->all();
        $itemNames = $itemDescriptions = app(TextDataService::class)->getMany(array_merge($nameIds, $descIds));

        foreach ($inventory as $key => $item) {
            try {
                $convertedItems->{$key} = $this->getItemInfo($item, $itemNames, $itemDescriptions);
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
    private function getItemInfo(object $item, array $itemNames, array $itemDescriptions): object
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
            'AssocFileIcon128' => $item->AssocFileIcon128,
            'AssocFileObj128' => $item->AssocFileObj128 != 'xxx' ? $item->AssocFileObj128 : null,
            'MaxStack' => ($item->MaxStack ?? 0) > 1 ? ($item->Data ?? 0) : 0,
            'Country' => match ((int) $item->Country) {0 => 'Chinese',1 => 'European',default => null,},
            'Gender' => match ((int) $item->ReqGender) {0 => 'Female',1 => 'Male',default => null,},
            'Degree' => (int) ceil($item->ItemClass / 3),
            'JobDegree' => config('item.job_degree')[$item->ItemClass] ?? null,
            'Type' => config('item.types')[$item->TypeID1][$item->TypeID2][$item->TypeID3][$item->TypeID4] ?? null,
            'Detail' => config('item.detail')[$item->Slot ?? 0] ?? null,
            'Icon' => $this->getItemIcon($item->AssocFileIcon128),
            'Name' => $this->getItemName($item->NameStrID128),
            'Desc' => $this->getItemDesc($item->DescStrID128),
            'SoxType' => $this->getSoxType($item),
            'SoxName' => $this->getSoxName($item),
            'WhiteInfo' => $this->getWhiteInfo($item),
            'BlueInfo' => $this->getBlueInfo($item),
            'TimeEnd' => $this->getTimeEnd($item),
        ];
    }

    private function formatDescription(?string $description): ?string
    {
        $description = trim((string) $description);

        if ($description === '' || $description === '0') {
            return null;
        }

        $description = str_replace(["\r\n", "\r", '/n'], "\n", $description);
        $description = strip_tags($description, '<sml2><sml3><br><strong><font>');
        $description = e($description);

        $description = preg_replace('#&lt;/?sml[23]&gt;#i', '', $description);
        $description = preg_replace('#&lt;br\s*/?&gt;#i', '<br />', $description);
        $description = preg_replace('#&lt;strong&gt;#i', '<strong>', $description);
        $description = preg_replace('#&lt;/strong&gt;#i', '</strong>', $description);
        $description = preg_replace_callback('#&lt;font\s+color=&quot;+([0-9,]+)&quot;+&gt;#i', static function (array $matches) {
            $parts = explode(',', $matches[1]);

            if (count($parts) === 4) {
                array_shift($parts);
            }

            if (count($parts) < 3) {
                return '';
            }

            return sprintf('<span style="color:#%02x%02x%02x;">', (int) $parts[0], (int) $parts[1], (int) $parts[2]);
        }, $description);
        $description = preg_replace('#&lt;/font&gt;#i', '</span>', $description);

        return nl2br($description, false);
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

    private function getItemName(?string $assocFile): string
    {
        return 'Unknown';
    }

    private function getItemDesc(?string $assocFile): string
    {
        return 'Unknown';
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

        return 'Normal';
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
        if ((int) ($item->TypeID1 ?? 0) !== 3 || ! in_array((int) ($item->TypeID2 ?? 0), [1, 4], true)) {
            return collect();
        }

        $blueInfo = collect();
        $isWheel = config('global.server.version') !== 'vSRO' && (int) ($item->MagParam1 ?? 0) >= 4611686018427387904;

        for ($i = config('global.server.version') !== 'vSRO' ? 2 : 1; $i <= min(12, (int) ($item->MagParamNum ?? 12)); $i++) {
            $param = (int) ($item->{"MagParam{$i}"} ?? 0);
            if ($param === 0) {
                continue;
            }

            $option = RefMagicOpt::getMagicOptions()['ID'][$param & 0xFFFF] ?? null;
            if (! $option) {
                continue;
            }

            $value = ($param >> 32) & 0xFFFFFFFF;

            if (! str_contains((string) $option->AttrType, '+')) {
                if ($option->MOptName128 === 'MATTR_DEC_MAXDUR') {
                    if (in_array((int) ($item->TypeID3 ?? 0), [5, 12], true) || ! array_key_exists($option->MOptName128, config('magopt.magic_attributes'))) {
                        continue;
                    }

                    $blueInfo->push((object) [
                        'ID' => (int) $option->ID,
                        'MOptName128' => $option->MOptName128,
                        'MLevel' => (int) $option->MLevel,
                        'Desc' => sprintf(config('magopt.magic_attributes')[$option->MOptName128], $value),
                        'Value' => $value,
                        'Percent' => null,
                    ]);
                } elseif ($option->MOptName128 === 'MATTR_NOT_REPARABLE') {
                    $blueInfo->push((object) [
                        'ID' => (int) $option->ID,
                        'MOptName128' => $option->MOptName128,
                        'MLevel' => (int) $option->MLevel,
                        'Desc' => sprintf(config('magopt.magic_attributes')[$option->MOptName128], (int) $option->Param3),
                        'Value' => (int) $option->Param3,
                        'Percent' => null,
                    ]);
                }

                continue;
            }

            if (! in_array($option->MOptName128, config('magopt.supported'), true) && ! ((int) ($item->TypeID3 ?? 0) === 13 && in_array($option->MOptName128, config('magopt.avatar'), true))) {
                continue;
            }

            if (! array_key_exists($option->MOptName128, config('magopt.magic_attributes'))) {
                continue;
            }

            $rangeOption = (int) $option->MLevel === intdiv((int) ($item->ItemClass ?? 0) - 1, 3) + 1 ? $option : (RefMagicOpt::getMagicOptions()['MOptName128'][$option->MOptName128][intdiv((int) ($item->ItemClass ?? 0) - 1, 3) + 1] ?? null);
            if (! $rangeOption) {
                continue;
            }

            $min = ((int) $rangeOption->Param2 >> 16) & 0xFFFF;
            $max = $min === 0 ? 0 : ((((int) $rangeOption->Param2 & 0xFFFF) === 0) ? $min : (((((int) $rangeOption->Param3 >> 16) & 0xFFFF) === 0) ? ((int) $rangeOption->Param2 & 0xFFFF) : ((((int) $rangeOption->Param3 & 0xFFFF) === 0) ? (((int) $rangeOption->Param3 >> 16) & 0xFFFF) : (((((int) $rangeOption->Param4 >> 16) & 0xFFFF) === 0) ? ((int) $rangeOption->Param3 & 0xFFFF) : ((((int) $rangeOption->Param4 & 0xFFFF) === 0) ? (((int) $rangeOption->Param4 >> 16) & 0xFFFF) : ((int) $rangeOption->Param4 & 0xFFFF))))));

            if ($value === 0 && in_array($option->MOptName128, ['MATTR_STR', 'MATTR_STR_SET', 'MATTR_INT', 'MATTR_INT_SET', 'MATTR_STR_AVATAR', 'MATTR_INT_AVATAR'], true)) {
                $value = (int) $option->MLevel;
            }

            if (in_array($option->MOptName128, ['MATTR_STR_3JOB', 'MATTR_INT_3JOB'], true)) {
                $value = ((int) $option->Param2 >> 16) & 0xFFFF;
            }

            if ($option->MOptName128 === 'MATTR_REPAIR') {
                $value = $value > 1 ? $value - 1 : 0;
            }

            $blueInfo->push((object) [
                'ID' => (int) $option->ID,
                'MOptName128' => $option->MOptName128,
                'MLevel' => (int) $option->MLevel,
                'Desc' => sprintf(config('magopt.magic_attributes')[$option->MOptName128], $value),
                'Value' => $value,
                'Percent' => in_array($option->MOptName128, config('magopt.percent'), true) && ($option->MOptName128 === 'MATTR_NASRUN_UMDU' || ! ((int) ($item->TypeID2 ?? 0) === 1 && in_array((int) ($item->TypeID3 ?? 0), [7, 13, 14], true))) ? ($max === $min ? 0 : (((($param >> 32) & 0xFFFFFFFF) === 0 && in_array($option->MOptName128, ['MATTR_STR', 'MATTR_STR_SET', 'MATTR_INT', 'MATTR_INT_SET', 'MATTR_STR_AVATAR', 'MATTR_INT_AVATAR'], true)) ? (int) (($value - $min) / ($max - $min) * 100) : max(0, (int) ((((($param >> 32) & 0xFFFFFFFF) - $min) / ($max - $min)) * 100)))) : null,
            ]);
        }

        if ((int) ($item->TypeID2 ?? 0) === 1 && (int) ($item->TypeID3 ?? 0) === 14) {
            // Devil's Spirit options are stored per item opt level.
            $abilities = RefAbilityByItemOptLevel::getItemAbilities()[(int) ($item->RefItemID ?: ($item->ID ?? 0))] ?? [];
            $levels = array_filter(array_keys($abilities), static fn ($level) => $level <= (int) ($item->OptLevel ?? 0));
            $link = $levels ? $abilities[max($levels)] : null;
            $attributes = config('magopt.magic_attributes');
            $supported = config('magopt.supported');

            foreach (RefMagicOptByItemOptLevel::getOptionsByLink()[$link] ?? [] as $row) {
                $option = RefMagicOpt::getMagicOptions()['ID'][(int) $row->RefMagicOptID] ?? null;

                if (! $option || ! in_array($option->MOptName128, $supported, true) || ! array_key_exists($option->MOptName128, $attributes)) {
                    continue;
                }

                $value = (int) $row->MagicOptValue;
                $blueInfo->push((object) [
                    'ID' => (int) $option->ID,
                    'MOptName128' => $option->MOptName128,
                    'MLevel' => (int) $option->MLevel,
                    'Desc' => sprintf($attributes[$option->MOptName128], $value),
                    'Value' => $value,
                    'Percent' => null,
                    'TooltipType' => (int) $row->TooltipType,
                ]);
            }
        }

        if (config('global.server.version') !== 'vSRO') {
            // iSRO packs stone counts and the durability penalty into MagParam1.
            $param = (int) ($item->MagParam1 ?? 0) - ($isWheel ? 4611686018427387904 : 0);
            $decMaxDur = $param >> 21;
            $class = intdiv((int) ($item->ItemClass ?? 0) - 1, 3) + 1;
            $stoneOptions = RefMagicOpt::getMagicOptions()['MOptName128'];

            if ($decMaxDur > 0 && ! in_array((int) ($item->TypeID3 ?? 0), [5, 12], true) && isset(config('magopt.magic_attributes')['MATTR_DEC_MAXDUR'])) {
                $blueInfo->push((object) [
                    'ID' => 1,
                    'MOptName128' => 'MATTR_DEC_MAXDUR',
                    'MLevel' => 1,
                    'Desc' => sprintf(config('magopt.magic_attributes')['MATTR_DEC_MAXDUR'], $decMaxDur),
                    'Value' => $decMaxDur,
                    'Percent' => null,
                ]);
            }

            foreach ([9 => 'MATTR_ASTRAL', 6 => 'MATTR_LUCK', 3 => 'MATTR_SOLID', 0 => 'MATTR_ATHANASIA'] as $shift => $name) {
                $count = ($param >> $shift) & 7;
                $options = $stoneOptions[$name] ?? [];
                $option = $options[$class] ?? ($options ? $options[array_key_last($options)] : null);

                if ($count > 0 && $count <= 6 && $option && isset(config('magopt.magic_attributes')[$name])) {
                    $blueInfo->push((object) [
                        'ID' => (int) $option->ID,
                        'MOptName128' => $name,
                        'MLevel' => (int) $option->MLevel,
                        'Desc' => sprintf(config('magopt.magic_attributes')[$name], $count),
                        'Value' => $count,
                        'Percent' => null,
                    ]);
                }
            }
        }

        return $blueInfo->sortBy('ID')->values();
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
            $magicOptions = RefMagicOpt::getMagicOptions()['ID'];

            for ($i = 1; $i <= min(12, (int) ($item->MagParamNum ?? 12)); $i++) {
                $param = (int) ($item->{"MagParam{$i}"} ?? 0);
                if ($param === 0) {
                    continue;
                }

                $option = $magicOptions[$param & 0xFFFF] ?? null;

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
