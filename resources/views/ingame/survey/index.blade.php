<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" >
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <link rel="stylesheet" type="text/css" media="all" href="{{ asset('ingame/web_poll/style.css') }}">
    <title>Survey</title>
    <script type="text/javascript" src="{{ asset('ingame/web_poll/library/config/jquery-1.4.2.min.js') }}"></script>
    <script type="text/javascript" src="{{ asset('ingame/web_poll/jquery.scroll.js') }}"></script>
    <style>.func .btn {width: 82px;}</style>
</head>
<body class="">
<div id="developer">
    <div id="content">
        @if (!$poll)
            <div dir="{{ $lang === 'eg' ? 'rtl' : 'ltr' }}">
                <p class="done">{{ $done }}</p>

                @isset($result)
                    <h1>{{ $result->{"subject_$lang"} }}</h1>

                    @foreach ($result->questions as $question)
                        @php($total = $question->answers->sum(fn ($answer) => $counts[$answer->idx] ?? 0))

                        <p class="done">{{ $question->{"question_$lang"} }}</p>
                        <table class="ques" width="90%">
                            @foreach ($question->answers as $answer)
                                <tr>
                                    <td width="80%">{{ $answer->{"answer_$lang"} }}</td>
                                    <td>{{ $total ? round(($counts[$answer->idx] ?? 0) * 100 / $total) : 0 }}%</td>
                                </tr>
                            @endforeach
                        </table>
                    @endforeach
                @endisset
            </div>
        @else
            <form id="survey" method="POST" action="{{ route('in-game.survey.submit') }}" dir="{{ $lang === 'eg' ? 'rtl' : 'ltr' }}">
                @csrf
                <input type="hidden" name="poll" value="{{ $poll->idx }}">
                <h1>{{ $poll->{"subject_$lang"} }}</h1>
                <p class="desc">{{ $poll->{"synopsis_$lang"} }}</p>

                @foreach ($poll->questions as $question)
                    <div class="ques">
                        <div class="tit">{{ $question->{"question_$lang"} }}</div>
                        @foreach ($question->answers as $answer)
                            <label>
                                <input type="radio" name="answers[{{ $question->idx }}]" value="{{ $answer->idx }}"
                                    @if (old("answers.{$question->idx}") == $answer->idx) checked @endif>
                                {{ $answer->{"answer_$lang"} }}<br>
                            </label>
                        @endforeach
                    </div>
                @endforeach
            </form>
        @endif
    </div>

    @if ($poll)
        <div id="closer">
            <div class="func">
                <div class="btn">
                    <button type="submit" form="survey" id="confirm">
                        {{ ['us' => 'Confirm', 'de' => 'Bestätigen', 'tr' => 'Onayla', 'es' => 'Confirmar', 'eg' => 'تأكيد'][$lang] }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>

<div id="alert" @if ($errors->any()) style="display:block" @endif>
    <div class="tit">Alert</div>
    <div class="note">{{ $errors->first() }}</div>
    <div class="func">
        <div class="btn btn-confirm"><button type="button">Ok</button></div>
    </div>
</div>

<script type="text/javascript">
    $('#content').scrollbar(); // Custom Scrollbar
    $('#alert button').click(function () { $('#alert').hide(); });
    // Old IE ignores the button's form="" attribute
    $('#confirm').click(function () {
        $('#survey').submit();
        return false;
    });
</script>
</body>
</html>
