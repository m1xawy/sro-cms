<?php

namespace App\Http\Controllers\InGame;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class BannerController extends Controller
{
    public function banner(Request $request)
    {
        $banners = collect(config('ingame.banner.items', []))
            ->filter(fn ($item) => is_array($item) && ! empty($item['enabled']) && ! empty($item['image']))
            ->values()
            ->all();

        return view('ingame.banner.index', ['banners' => $banners]);
    }
}
