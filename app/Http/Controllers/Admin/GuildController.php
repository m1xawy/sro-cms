<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SRO\Shard\Guild;
use App\Models\SRO\Shard\GuildMember;
use Illuminate\Http\Request;

class GuildController extends Controller
{
    public function index(Request $request)
    {
        $data = Guild::query()
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = substr($request->search, 0, 64);

                $q->where(function ($q) use ($search) {
                    $q->where('Name', 'like', "%{$search}%");

                    if (ctype_digit($search)) {
                        $q->orWhere('ID', (int) $search);
                    }
                });
            })
            ->orderBy('ID')
            ->paginate(20);

        return view('admin.guilds.index', compact('data'));
    }

    public function view(Guild $guild)
    {
        return view('admin.guilds.view', [
            'data' => $guild,
            'members' => GuildMember::getGuildInfoMembers($guild->ID),
        ]);
    }
}
