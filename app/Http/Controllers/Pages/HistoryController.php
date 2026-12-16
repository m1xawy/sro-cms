<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\SRO\Log\LogChatMessage;
use App\Models\SRO\Log\LogEventChar;
use App\Models\SRO\Log\LogEventItem;
use App\Models\SRO\Log\LogEventSiegeFortress;
use App\Models\SRO\Log\LogInstanceWorldInfo;
use App\Services\ScheduleService;

class HistoryController extends Controller
{
    public function index()
    {
        return view('pages.history.index');
    }

    public function schedule(ScheduleService $scheduleService)
    {
        abort_if(! config('global.history.schedule', true), 403);
        $data = $scheduleService->getEventSchedules();

        return view('pages.history.schedule', compact('data'));
    }

    public function unique()
    {
        abort_if(! config('global.history.unique', true), 403);
        $data = LogInstanceWorldInfo::getUniqueKill();

        return view('pages.history.unique', compact('data'));
    }

    public function uniqueAdvanced()
    {
        abort_if(! config('global.history.unique_advanced', false), 403);
        $data = LogInstanceWorldInfo::getAdvancedUniqueKill(5);

        return view('pages.history.unique-advanced', compact('data'));
    }

    public function fortress()
    {
        abort_if(! config('global.history.fortress', true), 403);
        $data = LogEventSiegeFortress::getFortressHistory(25);

        return view('pages.history.fortress', compact('data'));
    }

    public function global()
    {
        abort_if(! config('global.history.global', true), 403);
        $data = LogChatMessage::getGlobalChat(null, 25);

        return view('pages.history.global', compact('data'));
    }

    public function itemPlus()
    {
        abort_if(! config('global.history.item_plus', false), 403);
        $data = LogEventItem::getItemPlus(25);

        return view('pages.history.item-plus', compact('data'));
    }

    public function itemDrop()
    {
        abort_if(! config('global.history.item_drop', false), 403);
        $data = LogEventItem::getItemDrop(25);

        return view('pages.history.item-drop', compact('data'));
    }

    public function pvpKill()
    {
        abort_if(! config('global.history.pvp_kill', false), 403);
        $data = LogEventChar::getPvpKill(null, 25);

        return view('pages.history.pvp-kill', compact('data'));
    }

    public function jobKill()
    {
        abort_if(! config('global.history.job_kill', false), 403);
        $data = LogEventChar::getJobKill(null, 25);

        return view('pages.history.job-kill', compact('data'));
    }
}
