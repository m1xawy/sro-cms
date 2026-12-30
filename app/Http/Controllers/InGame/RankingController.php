<?php

namespace App\Http\Controllers\InGame;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RankingController extends Controller
{
    public function ranking(Request $request)
    {
        $ranking = collect(config('ingame.ranking.custom', []))
            ->filter(fn ($item) => is_array($item) && ! empty($item['enabled']) && ! empty($item['query']))
            ->all();

        $data = [];
        $errors = [];
        foreach ($ranking as $key => $item) {
            $query = (string) $item['query'];
            $cacheKey = "ingame_ranking_{$key}_" . md5($query);

            if (Cache::has($cacheKey)) {
                [$data[$key], $errors[$key]] = Cache::get($cacheKey);

                continue;
            }

            try {
                $rows = collect(DB::connection('shard')->select($query));
                Cache::put($cacheKey, [$rows, null], 600);

                [$data[$key], $errors[$key]] = [$rows, null];
            } catch (\Throwable $e) {
                report($e);

                [$data[$key], $errors[$key]] = [collect(), $e->getMessage()];
            }
        }

        return view('ingame.ranking.index', [
            'ranking' => $ranking,
            'data' => $data,
            'errors' => $errors,
            'topImage' => config('ranking.top_image', []),
        ]);
    }
}
