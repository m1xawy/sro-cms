<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Middleware\DeviceIdentity;
use App\Models\Error;
use App\Models\Vote;
use App\Services\VoteService;
use Illuminate\Http\Request;

class VoteController extends Controller
{
    public function index(Request $request)
    {
        abort_if(! config('global.vote.enabled', false), 403);
        $data = Vote::getVotes($request->ip(), $request->attributes->get(DeviceIdentity::ATTRIBUTE));

        return view('account.vote.index', compact('data'));
    }

    public function voting(string $site, Request $request)
    {
        $voteSites = config('vote');
        abort_if(! isset($voteSites[$site]) || ! $voteSites[$site]['enabled'], 404);

        $config = $voteSites[$site];
        $user = $request->user();
        $deviceId = $request->attributes->get(DeviceIdentity::ATTRIBUTE);

        if (! $deviceId) {
            Error::log(['subject' => $config['route'].' voting', 'message' => 'Device ID not detected | User ID: '.($user?->jid ?? 'guest').' | IP: '.$request->ip()]);

            return back()->with('error', 'Device not detected. Please refresh the page and try again.');
        }

        if ($voteLog = Vote::activeVote($config['route'], $request->ip(), $deviceId)) {
            return back()->with('error', "You have already voted. Please wait until {$voteLog->expire} to vote again for {$config['name']}.");
        }

        Vote::updateOrCreate(
            ['jid' => $user->jid, 'site' => $config['route']],
            [
                'ip' => $request->ip(),
                'fingerprint' => $deviceId,
                // 'expire' => now()->addHours($config['timeout']),
            ]
        );

        $url = str_replace('{JID}', urlencode($user->jid), $config['url']);

        return redirect()->away($url);
    }

    public function postback($site, Request $request, VoteService $voteService)
    {
        $voteSites = config('vote');

        if (! isset($voteSites[$site]) || ! $voteSites[$site]['enabled']) {
            Error::log(['subject' => $site.' postback', 'message' => 'Vote site not found or disabled | IP: '.$request->ip()]);

            return response('Vote Site not found or disabled.', 403);
        }

        $methodName = 'postback'.ucfirst($site);
        if (! method_exists($voteService, $methodName)) {
            Error::log(['subject' => $site.' postback', 'message' => 'Invalid postback method | IP: '.$request->ip()]);

            return response('Invalid postback method.', 403);
        }

        return $voteService->$methodName($request);
    }
}
