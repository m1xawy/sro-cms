<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\SRO\Log\LogInstanceWorldInfo;
use App\Models\SRO\Shard\Char;
use App\Models\SRO\Shard\Guild;
use App\Models\SRO\Shard\GuildMember;
use App\Models\SRO\Shard\RefObjCommon;

class RankingController extends Controller
{
    public function player()
    {
        $data = Char::getPlayerRanking();

        $config = (object) [
            'topImage' => config('ranking.top_image'),
            'characterRace' => config('ranking.character_race'),
        ];

        return response()->json([
            'status' => 'success',
            'data' => $data,
            'config' => $config,
        ]);
    }

    public function guild()
    {
        $data = Guild::getGuildRanking();

        $config = (object) [
            'topImage' => config('ranking.top_image'),
        ];

        return response()->json([
            'status' => 'success',
            'data' => $data,
            'config' => $config,
        ]);
    }

    public function unique()
    {
        $data = LogInstanceWorldInfo::getUniqueRanking();

        $config = (object) [
            'uniqueList' => config('ranking.uniques'),
            'topImage' => config('ranking.top_image'),
            'characterRace' => config('ranking.character_race'),
        ];

        return response()->json([
            'status' => 'success',
            'data' => $data,
            'config' => $config,
        ]);
    }

    public function level()
    {
        $data = Char::getLevelRanking();

        $config = (object) [
            'topImage' => config('ranking.top_image'),
            'characterRace' => config('ranking.character_race'),
        ];

        return response()->json([
            'status' => 'success',
            'data' => $data,
            'config' => $config,
        ]);
    }

    public function fortress_player()
    {
        $data = GuildMember::getFortressPlayerRanking();

        $config = (object) [
            'topImage' => config('ranking.top_image'),
            'characterRace' => config('ranking.character_race'),
        ];

        return response()->json([
            'status' => 'success',
            'data' => $data,
            'config' => $config,
        ]);
    }

    public function fortress_guild()
    {
        $data = Guild::getFortressGuildRanking();

        $config = (object) [
            'topImage' => config('ranking.top_image'),
        ];

        return response()->json([
            'status' => 'success',
            'data' => $data,
            'config' => $config,
        ]);
    }

    public function characterView($name)
    {
        $char = Char::getCharByName($name);

        $config = (object) [
            'topImage' => config('ranking.top_image'),
            'characterRace' => config('ranking.character_race'),
        ];

        $armor = collect((array) $char->getCharInventorySet())->filter(fn ($entry) => in_array((int) $entry->Slot, [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12], true))->values();
        $avatar = collect((array) $char->charInventoryAvatar)->filter(fn ($entry) => in_array((int) $entry->Slot, [0, 1, 2, 3, 4], true))->values();
        $job = collect((array) $char->charInventoryJob)->filter(fn ($entry) => in_array((int) $entry->Slot, [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12], true))->values();

        $allRefItemIds = $armor->map(fn ($entry) => (int) $entry->ItemInfo->RefItemID)
            ->merge($avatar->map(fn ($entry) => (int) $entry->ItemInfo->RefItemID))
            ->merge($job->map(fn ($entry) => (int) $entry->ItemInfo->RefItemID))
            ->push((int) $char->RefObjID)
            ->unique()
            ->all();

        $modelPaths = RefObjCommon::whereIn('ID', $allRefItemIds)->pluck('AssocFileObj128', 'ID');

        return response()->json([
            'status' => 'success',
            'data' => $char,
            'inventory' => [
                'equipment' => $char->getCharInventorySet(),
                'avatar' => $char->charInventoryAvatar,
                'job' => $char->charInventoryJob,
            ],
            'model' => [
                'base' => trim((string) ($modelPaths[(int) $char->RefObjID] ?? '')) ?: null,
                'equipment' => $armor->map(fn ($entry) => [
                    'slot' => (int) $entry->Slot,
                    'bsr' => trim((string) ($modelPaths[(int) $entry->ItemInfo->RefItemID] ?? '')),
                ]),
                'avatar' => $avatar->map(fn ($entry) => [
                    'slot' => (int) $entry->Slot,
                    'bsr' => trim((string) ($modelPaths[(int) $entry->ItemInfo->RefItemID] ?? '')),
                ])
                ->filter(fn ($entry) => $entry['bsr'] !== '')
                ->values()
                ->all(),
                'job' => $job->map(fn ($entry) => [
                    'slot' => (int) $entry->Slot,
                    'bsr' => trim((string) ($modelPaths[(int) $entry->ItemInfo->RefItemID] ?? '')),
                ])
                ->filter(fn ($entry) => $entry['bsr'] !== '')
                ->values()
                ->all(),
            ],
            'config' => $config,
        ]);
    }

    public function guildView($name)
    {
        $guild = Guild::getGuildByName($name);

        return response()->json([
            'status' => 'success',
            'data' => $guild,
            'members' => $guild->members,
        ]);
    }
}
