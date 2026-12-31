<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta name="robots" content="index, follow" />
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>{{ config('app.name') }} - Fortress Ranking</title>
    <link href="{{ asset('ingame/ranking/images/favicon.png') }}" rel="shortcut icon" type="image/vnd.microsoft.icon" />
    <style>
        body,html {
            font-family: Arial, "Helvetica Neue", Helvetica, sans-serif;
            color: #ffffff;
            margin: 0;
            padding: 0;
            overflow: hidden;
            background-color:#FF0000;
            background: url('{{ asset('ingame/ranking/images/bg.png') }}') 0 0 repeat;
        }
        #rankmain {
            width: 250px;
            height: 569px;
            background: url('{{ asset('ingame/ranking/images/rankbg.png') }}') 0 0 no-repeat;
            position: absolute;
            top: 0;
            left: 0;
            overflow: hidden;
        }
        #rankmain #rankmenu_container {
            width: 245px;
            height: 44px;
            background: url('{{ asset('ingame/ranking/images/menubg1.png') }}') 0 0 no-repeat;
            margin: 5px auto 0 auto;
        }
        #rankmain #rankmenu_container ul {
            list-style-type: none;
            padding: 0;
            margin: 4px 0 0 3px;
            float: left;
            display: flex;
        }
        #rankmain #rankmenu_container ul li {
            display: inline;
            width: 110px;
            height: 34px;
            background: url('{{ asset('ingame/ranking/images/button_nonselected.png') }}') 0 0 no-repeat;
        }
        #rankmain #rankmenu_container ul li.selected {
            background: url('{{ asset('ingame/ranking/images/button_selected.png') }}') 0 0 no-repeat;
        }
        #rankmain #rankmenu_container ul li.selected a {
            color: #c2e1a4;
        }
        #rankmain #rankmenu_container ul li a {
            display: inline-block;
            color: #8c7c63;
            text-decoration: none;
            font-size: 12px;
            width: 110px;
            height: 34px;
            line-height: 34px;
            text-align: center;
        }
        #rankmain #rankmenu_container ul li a:hover {
            text-decoration: none;
        }
        .table_rank {
            margin: 0 auto;
            width: 245px;
            border-top: 1px solid #564e41;
            border-left: 1px solid #564e41;
            border-right: 1px solid #564e41;
        }
        .table_rank th {
            background-color: #211c17;
            font-size: 12px;
            color: #e8cf9a;
            border-bottom: 1px solid #564e41;
        }
        .table_rank .th1 { width: 25px; height: 24px; }
        .table_rank .th2 { width: 180px; height: 24px; text-align: left; padding-left: 20px; }
        .table_rank .th3 { width: 50px; height: 24px; }
        .table_rank td {
            color: #8a834e;
            font-size: 12px;
            border-bottom: 1px solid #564e41;
        }
        .table_rank .td1 { width: 25px; height: 21px; text-align: center; }
        .table_rank .td4 { width: 155px; height: 21px; text-align: left; }
        .table_rank .td5 { width: 50px; height: 21px; text-align: center; }
    </style>
</head>
<body>
<div id="rankmain">
    <div id="rankmenu_container">
        <ul id="rank-menu">
            @forelse($ranking as $key => $item)
                <li class="{{ $loop->first ? 'selected' : '' }}" onclick="return showRanking(this, {{ $loop->index }});">
                    <a href="#" onclick="return false;">{{ $item['name'] ?? ucfirst(str_replace('_', ' ', $key)) }}</a>
                </li>
            @empty
                <li class="selected"><a href="#" onclick="return false;">Ranking</a></li>
            @endforelse
        </ul>
    </div>

    <div id="rank-panels">
        @forelse($ranking as $key => $item)
            <div class="rank-panel" style="{{ $loop->first ? '' : 'display:none;' }}">
                <table class="table_rank" cellpadding="0" cellspacing="0">
                    <tr>
                        <th class="th1">#</th>
                        <th class="th2" colspan="2">{{ str_contains(strtolower((string) $key), 'guild') ? 'Guild' : 'Character' }}</th>
                        <th class="th3">Kill</th>
                    </tr>
                    @forelse(($data[$key] ?? collect()) as $row)
                        <tr onMouseOver='this.style.background="#2e261e"' onMouseOut='this.style.background="none"'>
                            <td class="td1">{{ $loop->iteration }}</td>
                            <td class="td1">
                                @if(isset($row->RefObjID))
                                    <img src="{{ asset('ingame/ranking/images/' . ((int) $row->RefObjID > 2000 ? 'european' : 'chinese') . '.png') }}" class="m-auto" style="vertical-align:text-top" />
                                @else
                                    &nbsp;
                                @endif
                            </td>
                            <td class="td4">{{ data_get($row, 'Character', data_get($row, 'CharName16', data_get($row, 'Guild', data_get($row, 'Name', data_get($row, collect(array_keys((array) $row))->reject(fn ($col) => in_array($col, ['ID', 'CharID', 'GuildID', 'RefObjID']))->first(), ''))))) }}</td>
                            <td class="td5">{{ data_get($row, 'Kill', data_get($row, 'Kills', data_get($row, 'Point', data_get($row, 'Points', data_get($row, 'GuildWarKill', data_get($row, 'TotalKills', data_get($row, collect(array_keys((array) $row))->reject(fn ($col) => in_array($col, ['ID', 'CharID', 'GuildID', 'RefObjID']))->last(), ''))))))) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" style="text-align:center">{{ ! empty($errors[$key]) ? 'Error loading data.' : 'No record found' }}</td>
                        </tr>
                    @endforelse
                </table>
            </div>
        @empty
            <div class="rank-panel">
                <table class="table_rank" cellpadding="0" cellspacing="0">
                    <tr>
                        <th class="th1">#</th>
                        <th class="th2" colspan="2">Character</th>
                        <th class="th3">Kill</th>
                    </tr>
                    <tr>
                        <td colspan="4" style="text-align:center">No ranking configured.</td>
                    </tr>
                </table>
            </div>
        @endforelse
    </div>
</div>

<script type="text/javascript">
    setTimeout('document.location.reload()', 15000);

    function showRanking(li, index) {
        var menu = document.getElementById('rank-menu');
        if (menu) {
            var items = menu.getElementsByTagName('li');
            for (var i = 0; i < items.length; i++) {
                items[i].className = '';
            }
        }
        li.className = 'selected';

        var container = document.getElementById('rank-panels');
        if (!container) {
            return false;
        }

        var panels = container.getElementsByTagName('div');
        var panelIndex = 0;
        for (var j = 0; j < panels.length; j++) {
            if (panels[j].className.indexOf('rank-panel') === -1) {
                continue;
            }
            panels[j].style.display = (panelIndex === index) ? '' : 'none';
            panelIndex++;
        }

        return false;
    }
</script>
</body>
</html>
