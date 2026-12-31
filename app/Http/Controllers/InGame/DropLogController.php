<?php

namespace App\Http\Controllers\InGame;

use App\Http\Controllers\Controller;

class DropLogController extends Controller
{
    public function index()
    {
        return view('ingame.drop-logs.index');
    }
}
