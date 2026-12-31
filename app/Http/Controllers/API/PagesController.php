<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Download;
use App\Models\News;
use App\Models\SRO\Account\ShardCurrentUser;
use App\Models\SRO\Log\LogEventItem;
use App\Models\SRO\Log\LogInstanceWorldInfo;
use App\Services\ScheduleService;
use Carbon\Carbon;

class PagesController extends Controller
{
    public function news()
    {
        $data = News::getPosts();

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function download()
    {
        $data = Download::getDownloads();

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function schedule(ScheduleService $scheduleService)
    {
        $data = $scheduleService->getEventSchedules();

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function uniques()
    {
        $data = LogInstanceWorldInfo::getUniqueKill();

        $config = (object) [
            'uniqueList' => config('ranking.uniques'),
            'characterRace' => config('ranking.character_race'),
        ];

        return response()->json([
            'status' => 'success',
            'data' => $data,
            'config' => $config,
        ]);
    }

    public function onlineCounter()
    {
        $onlinePlayer = ShardCurrentUser::getOnlineCounter();
        $maxPlayer = (int)config('global.max_player', 1000);
        $fakePlayer = (int)config('global.fake_player', 0);

        return response()->json([
            'status' => 'success',
            'onlinePlayer' => $onlinePlayer,
            'maxPlayer' => $maxPlayer,
            'fakePlayer' => $fakePlayer,
        ]);
    }

    public function dropLogs()
    {
        abort_if(! config('global.history.item_drop', false), 403);

        $data = collect(LogEventItem::getItemDrop(500))->map(function ($row) {
            $eventTime = $row->EventTime ?? null;
            $dateFormatted = '';

            if ($eventTime) {
                try {
                    $dateFormatted = Carbon::parse($eventTime)->format('d.m.Y | H:i:s');
                } catch (\Throwable $e) {
                    $dateFormatted = (string) $eventTime;
                }
            }

            return [
                'CharID' => $row->CharID ?? null,
                'ItemRefID' => $row->ItemRefID ?? null,
                'Serial64' => $row->Serial64 ?? null,
                'EventTime' => $eventTime,
                'CharName16' => $row->CharName16 ?? null,
                'CurLevel' => $row->CurLevel ?? null,
                'Degree' => $row->Degree ?? null,
                'ItemIcon' => $row->ItemIcon ?? null,
                'ItemCode' => $row->ItemCode ?? null,
                'ItemName' => $row->ItemName ?? $row->ItemCode ?? null,
                'MobCode' => $row->MobCode ?? null,
                'MobName' => $row->MobName ?? $row->MobCode ?? null,
                'Type' => $row->Type ?? null,
                'DateFormatted' => $dateFormatted,
                'IconUrl' => !empty($row->ItemIcon) ? asset('icon/'.ltrim($row->ItemIcon, '/')) : '',
            ];
        })->values();

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }
}
