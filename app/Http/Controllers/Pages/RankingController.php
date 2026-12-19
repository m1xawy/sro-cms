<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\SRO\Log\LogEventChar;
use App\Models\SRO\Log\LogInstanceWorldInfo;
use App\Models\SRO\Shard\Char;
use App\Models\SRO\Shard\CharTradeConflictJob;
use App\Models\SRO\Shard\CharTrijob;
use App\Models\SRO\Shard\Guild;
use App\Models\SRO\Shard\GuildMember;
use App\Models\SRO\Shard\TrainingCampHonorRank;
use App\Services\CrestService;
use App\Services\DDJService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RankingController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'type' => 'nullable|in:player,guild',
            'search' => ['nullable', 'string', 'max:64', 'regex:/^[\[\]a-zA-Z0-9_ ]{1,64}$/'],
        ]);

        $type = $validated['type'] ?? 'player';
        $search = $validated['search'] ?? '';

        $data = Char::getPlayerRanking(25, 0, $search);

        if ($type === 'guild') {
            $data = Guild::getGuildRanking(25, 0, $search);
        }

        $config = (object) collect(config('ranking.menu'))
            ->merge(config('ranking.custom'))
            ->map(fn ($item) => (object) $item)
            ->sortBy(fn ($item) => (int) ($item->sort ?? PHP_INT_MAX))
            ->values();

        return view('pages.ranking.index', [
            'data' => $data,
            'config' => $config,
            'type' => $type,
        ]);
    }

    public function playerRanking()
    {
        abort_if(!config('ranking.menu.ranking_player.enabled', false), 404);
        $data = Char::getPlayerRanking();

        return view('pages.ranking.ranking.player', compact('data'));
    }

    public function guildRanking()
    {
        abort_if(!config('ranking.menu.ranking_guild.enabled', false), 404);
        $data = Guild::getGuildRanking();

        return view('pages.ranking.ranking.guild', compact('data'));
    }

    public function uniqueRanking()
    {
        abort_if(!config('ranking.menu.ranking_unique.enabled', false), 404);
        $data = LogInstanceWorldInfo::getUniqueRanking();

        return view('pages.ranking.ranking.unique', compact('data'));
    }

    public function uniqueMonthlyRanking()
    {
        abort_if(!config('ranking.menu.ranking_unique_monthly.enabled', false), 404);
        $data = LogInstanceWorldInfo::getUniqueRanking(true, 25);

        return view('pages.ranking.ranking.unique-monthly', compact('data'));
    }

    public function fortressPlayerRanking()
    {
        abort_if(!config('ranking.menu.ranking_fortress_player.enabled', false), 404);
        $data = GuildMember::getFortressPlayerRanking();

        return view('pages.ranking.ranking.fortress-player', compact('data'));
    }

    public function fortressGuildRanking()
    {
        abort_if(!config('ranking.menu.ranking_fortress_guild.enabled', false), 404);
        $data = Guild::getFortressGuildRanking();

        return view('pages.ranking.ranking.fortress-guild', compact('data'));
    }

    public function honorRanking()
    {
        abort_if(!config('ranking.menu.ranking_honor.enabled', false), 404);
        $data = TrainingCampHonorRank::getHonorRanking();

        return view('pages.ranking.ranking.honor', compact('data'));
    }

    public function jobRanking()
    {
        abort_if(!config('ranking.menu.ranking_job.enabled', false), 404);
        if (config('global.server.version') === 'vSRO') {
            $data = CharTrijob::getJobRanking();
        } else {
            $data = CharTradeConflictJob::getJobRanking();
        }

        $config = (object) collect(config('ranking.job_menu'))
            ->map(fn ($item) => (object) $item)
            ->sortBy(fn ($item) => (int) ($item->sort ?? PHP_INT_MAX))
            ->values();

        return view('pages.ranking.ranking.job', [
            'data' => $data,
            'config' => $config,
        ]);
    }

    public function jobAllRanking()
    {
        abort_if(!config('ranking.job_menu.ranking_job_all.enabled', false), 404);
        if (config('global.server.version') === 'vSRO') {
            $data = CharTrijob::getJobRanking();
        } else {
            $data = CharTradeConflictJob::getJobRanking();
        }

        return view('pages.ranking.ranking.job-all', compact('data'));
    }

    public function jobHunterRanking()
    {
        abort_if(!config('ranking.job_menu.ranking_job_hunters.enabled', false), 404);
        if (config('global.server.version') === 'vSRO') {
            $data = CharTrijob::getJobRanking(25, 3);
        } else {
            $data = CharTradeConflictJob::getJobRanking(25, 1);
        }

        return view('pages.ranking.ranking.job-hunter', compact('data'));
    }

    public function jobThieveRanking()
    {
        abort_if(!config('ranking.job_menu.ranking_job_thieves.enabled', false), 404);
        if (config('global.server.version') === 'vSRO') {
            $data = CharTrijob::getJobRanking(25, 2);
        } else {
            $data = CharTradeConflictJob::getJobRanking(25, 2);
        }

        return view('pages.ranking.ranking.job-thieve', compact('data'));
    }

    public function jobTraderRanking()
    {
        abort_if(!config('ranking.job_menu.ranking_job_traders.enabled', false), 404);
        if (config('global.server.version') === 'vSRO') {
            $data = CharTrijob::getJobRanking(25, 1);
        } else {
            $data = CharTradeConflictJob::getJobRanking(25, 3);
        }

        return view('pages.ranking.ranking.job-trader', compact('data'));
    }

    public function pvpKDRanking()
    {
        abort_if(!config('ranking.menu.ranking_pvp_kd.enabled', false), 404);
        $data = LogEventChar::getKDRanking('pvp', 25);

        return view('pages.ranking.ranking.pvp-kd', compact('data'));
    }

    public function jobKDRanking()
    {
        abort_if(!config('ranking.menu.ranking_job_kd.enabled', false), 404);
        $data = LogEventChar::getKDRanking('job', 25);

        return view('pages.ranking.ranking.job-kd', compact('data'));
    }

    public function customRanking(string $type)
    {
        $ranking = config("ranking.custom.$type");
        if (!$ranking || empty($ranking['enabled'])) {
            abort(404, "Ranking type [$type] not found or disabled.");
        }

        $query = $ranking['query'] ?? null;
        abort_if(empty($query), 404, "Ranking type [$type] has no query configured.");
        $data = Cache::remember("custom_ranking_{$type}", 600, function () use ($query) {
            return collect(
                DB::connection('shard')->select($query)
            );
        });

        return view('pages.ranking.ranking.custom', [
            'data' => $data,
        ]);
    }

    public function characterView($name)
    {
        $data = Char::getCharByName($name);

        return view('pages.ranking.character.index', compact('data'));
    }

    public function guildView($name)
    {
        $data = Guild::getGuildByName($name);

        return view('pages.ranking.guild.index', compact('data'));
    }

    public function guildCrest(string $bin)
    {
        abort_if(!ctype_xdigit($bin) || strlen($bin) > 512 || strlen($bin) % 2 !== 0, 404, 'Invalid crest data.');

        $image = CrestService::generateGuildCrest($bin);

        return response()->stream(
            function () use ($image) {
                imagepng($image);
                imagedestroy($image);
            },
            200,
            ['Content-Type' => 'image/png']
        );
    }

    public function itemIcon(string $path, DDJService $icons)
    {
        $image = $icons->generateItemIcon($path);

        abort_if($image === null, 404);

        return response()->stream(
            function () use ($image) {
                imagepng($image);
                imagedestroy($image);
            },
            200,
            [
                'Content-Type' => 'image/png',
                'Cache-Control' => 'public, max-age=604800, immutable',
            ]
        );
    }
}
