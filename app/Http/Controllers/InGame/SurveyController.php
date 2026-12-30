<?php

namespace App\Http\Controllers\InGame;

use App\Http\Controllers\Controller;
use App\Models\SRO\Account\TbUser;
use App\Models\SRO\Account\VoteMain;
use App\Models\SRO\Account\VoteUser;
use App\Models\SRO\Shard\Char;
use App\Models\SRO\Shard\RefObjCommon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SurveyController extends Controller
{
    private const LANGS = ['us', 'de', 'tr', 'es', 'eg'];

    // Game URL: /in-game/survey?values=jid|shard|charname|level|job|class|country|key
    public function survey(Request $request)
    {
        if ($request->query('values') === null) {
            $user = $request->session()->get('survey');

            if (!$user) {
                return view('ingame.survey.index', ['poll' => null, 'done' => 'noparam', 'lang' => 'us']);
            }

            return $this->page($user);
        }

        $values = explode('|', (string) $request->query('values'));

        if (count($values) !== 8) {
            return view('ingame.survey.index', ['poll' => null, 'done' => 'noparam', 'lang' => 'us']);
        }

        [$jid, $shard, $charname, $level, $job, $class, $country, $key] = $values;
        $salt = config('global.server.saltKey');
        $expected = strtoupper(md5($jid . $shard . $charname . $level . $job . $class . $country . $salt));

        if (!$salt || !hash_equals($expected, $key)) {
            return view('ingame.survey.index', ['poll' => null, 'done' => 'Invalid Key!', 'lang' => 'us']);
        }

        if (!TbUser::where('JID', (int) $jid)->exists()) {
            return view('ingame.survey.index', ['poll' => null, 'done' => 'Invalid User!', 'lang' => 'us']);
        }

        $lang = strtolower($country);

        $request->session()->put('survey', [
            'jid' => (int) $jid,
            'shard' => (int) $shard,
            'charname' => $charname,
            'level' => (int) $level,
            'job' => $job,
            'class' => $class,
            'country' => $country,
            'lang' => in_array($lang, self::LANGS) ? $lang : 'us',
        ]);

        return redirect()->route('in-game.survey');
    }

    public function submit(Request $request)
    {
        $user = $request->session()->get('survey');

        if (!$user) {
            return redirect()->route('in-game.survey');
        }

        $data = $request->validate([
            'poll' => 'required|integer',
            'answers' => 'nullable|array',
            'answers.*' => 'integer',
        ]);

        $poll = VoteMain::with('questions.answers')
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now())
            ->find($data['poll']);

        if (!$poll) {
            return redirect()->route('in-game.survey');
        }

        $details = [];

        foreach ($poll->questions as $question) {
            $answer = $data['answers'][$question->idx] ?? null;

            if (!$question->answers->contains('idx', $answer)) {
                $messages = [
                    'us' => 'Please answer all questions.',
                    'de' => 'Bitte beantworten Sie alle Fragen.',
                    'tr' => 'Lütfen tüm soruları cevaplayın.',
                    'es' => 'Por favor, responda todas las preguntas.',
                    'eg' => 'من فضلك أجب على جميع الأسئلة.',
                ];

                return back()->withErrors(['answers' => $messages[$user['lang']]])->withInput();
            }

            $details[] = ['que_num' => $question->idx, 'ans_num' => $answer];
        }

        try {
            DB::connection('account')->transaction(function () use ($request, $user, $poll, $details) {
                $vote = VoteUser::create([
                    'cp_jid' => $user['jid'],
                    'poll_num' => $poll->idx,
                    'shard_id' => $user['shard'],
                    'charname' => $user['charname'],
                    'charlevel' => $user['level'],
                    'job' => $user['job'],
                    'class' => $user['class'],
                    'country_code' => $user['country'],
                    'ip' => substr($request->ip(), 0, 15),
                    'reg_date' => now(),
                ]);

                $vote->details()->createMany($details);

                // Inside the transaction: if delivery fails, the vote is rolled back too
                if ($poll->giveitem_code && $poll->giveitem_qty > 0) {
                    $char = Char::where('CharName16', $user['charname'])->firstOrFail();
                    $itemID = RefObjCommon::where('CodeName128', $poll->giveitem_code)->value('ID');

                    $char->deliverItem((int) $itemID, (int) $poll->giveitem_qty);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Double submit: the first vote is already saved
        }

        return redirect()->route('in-game.survey')->with('voted', $poll->idx);
    }

    private function page(array $user)
    {
        $voted = VoteUser::where('cp_jid', $user['jid'])->orderByDesc('idx')->pluck('poll_num');

        $poll = VoteMain::with('questions.answers')
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now())
            ->whereNotIn('idx', $voted)
            ->orderByDesc('end_date')
            ->first();

        // Right after voting show the results, even if another survey is waiting
        if ($poll && !session('voted')) {
            return view('ingame.survey.index', ['poll' => $poll, 'done' => null, 'lang' => $user['lang']]);
        }

        $result = VoteMain::with('questions.answers')->find(session('voted') ?? $voted->first());

        if (!$result) {
            return view('ingame.survey.index', ['poll' => null, 'done' => 'There is no survey currently running.', 'lang' => $user['lang']]);
        }

        $counts = DB::connection('account')
            ->table('VOTE_USER_DETAIL')
            ->whereIn('que_num', $result->questions->pluck('idx'))
            ->groupBy('ans_num')
            ->selectRaw('ans_num, COUNT(*) as total')
            ->pluck('total', 'ans_num');

        return view('ingame.survey.index', [
            'poll' => null,
            'result' => $result,
            'counts' => $counts,
            'done' => $result->{"message_{$user['lang']}"} ?: "We've received your feedback",
            'lang' => $user['lang'],
        ]);
    }
}
