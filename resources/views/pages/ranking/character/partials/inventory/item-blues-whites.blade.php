<img src="{{ asset('/images/com_itemsign.png') }}" class="" style="display: inline-block" alt="">

@if(in_array((int) $item->TypeID2, [4], true))
    <span style="color:#50cecd;font-weight: bold;margin-left: 5px">
        {{ $item->Name }} {{ ($item->OptLevel > 0) ? '(+' . $item->OptLevel . ')' : '' }}
    </span>
@elseif(!in_array((int) $item->TypeID3, [13, 14], true) && ($item->SoxType || $item->BlueInfo->isNotEmpty() || ($item->OptLevel + $item->nOptValue) > 0))
    <span style="color:#{{ $item->SoxType ? 'f2e43d' : '50cecd' }};font-weight: bold;margin-left: 5px">
        {{ $item->Name }} {{ (($item->OptLevel + $item->nOptValue) > 0) ? '(+' . ($item->OptLevel + $item->nOptValue) . ')' : '' }}
    </span>
@else
    <span style="font-weight: bold;margin-left: 5px">
        {{ $item->Name }} {{ (($item->OptLevel + $item->nOptValue) > 0) ? '(+' . ($item->OptLevel + $item->nOptValue) . ')' : '' }}
    </span>
@endif
<br /><br />

@if($item->SoxType && !in_array((int) $item->TypeID2, [4], true))
    <b style="color:#f2e43d;">{{ $item->SoxType }}</b><br />
@endif

@if($item->SoxName && !in_array((int) $item->TypeID2, [4], true))
    <span style="color:#53EE92;font-weight: bold;">{{ $item->SoxName }}</span><br />
@endif

<span style="color:#efdaa4;">
    @isset($item->Type)
        {{ __('Sort of item:') }} {{ $item->Type }}<br />
    @endisset

    @if(in_array((int) $item->TypeID2, [1, 4], true) && !in_array((int) $item->TypeID3, [13, 14], true))
        @if(in_array((int) $item->TypeID2, [4], true) || (int) $item->TypeID3 !== 7)
            @isset($item->Detail)
                {{ __('Mounting part:') }} {{ $item->Detail }}<br />
            @endisset
        @endif
        @if(in_array((int) $item->TypeID2, [4], true))
            @isset($item->JobDegree)
                {{ __('Level:') }} {{ $item->JobDegree }}<br />
            @endisset
        @elseif(in_array((int) $item->TypeID3, [1, 2, 3, 4, 5, 6, 9, 10, 11, 12], true))
            @isset($item->Degree)
                {{ __('Degree: :degree degrees', ['degree' => $item->Degree]) }}<br />
            @endisset
        @endif

        <br />
    @endif
</span>

@if(!config("global.item_stats_jid_{$data->jid}") || auth()->user()?->role?->is_admin)
    @if($item->WhiteInfo)
        @foreach($item->WhiteInfo as $sWhites)
            @if(!empty($sWhites))
                {{ $sWhites }}<br />
            @endif
        @endforeach
        <br />
    @endif
@endif

@if(in_array((int) $item->TypeID2, [4], true))
    @if($item->ReqLevel1)
        {{ __('Job level:') }} {{ $item->ReqLevel1 }}<br />
    @endif
@elseif(config('global.server.version') === 'vSRO')
    @if($item->ReqLevel1)
        {{ __('Reqiure level:') }} {{ $item->ReqLevel1 }}<br />
    @endif
@else
    @foreach([1, 2, 3, 4] as $i)
        @if((int) $item->{"ReqLevelType{$i}"} === 1 && (int) $item->{"ReqLevel{$i}"} > 0)
            {{ __('Reqiure level:') }} {{ (int) $item->{"ReqLevel{$i}"} }}<br />
        @elseif(in_array((int) $item->{"ReqLevelType{$i}"}, [2, 3, 4], true) && (int) $item->{"ReqLevel{$i}"} > 0 && $item->Country)
            {{ __('Job grade:') }} {{ __([2 => 'Trader', 3 => 'Thief', 4 => 'Hunter'][(int) $item->{"ReqLevelType{$i}"}]) }} {{ (int) $item->{"ReqLevel{$i}"} }}<br />
        @elseif((int) $item->{"ReqLevelType{$i}"} === 10 && (int) $item->{"ReqLevel{$i}"} > 0)
            {{ __('Guild level:') }} {{ (int) $item->{"ReqLevel{$i}"} }}<br />
        @elseif((int) $item->{"ReqLevel{$i}"} > 0 && (config('ranking.skill_mastery')[(int) $item->{"ReqLevelType{$i}"}]['name'] ?? null))
            {{ __('Mastery level:') }} {{ config('ranking.skill_mastery')[(int) $item->{"ReqLevelType{$i}"}]['name'] }} {{ __('Mastery') }} {{ (int) $item->{"ReqLevel{$i}"} }}<br />
        @endif
    @endforeach
@endif

@if(!in_array((int) $item->TypeID3, [13, 14], true))
    @isset($item->Gender)
        {{ $item->Gender }}<br />
    @endisset
    @isset($item->Country)
        {{ $item->Country }}<br />
    @endisset
@endif

@if(in_array((int) $item->TypeID3, [13, 14], true) || in_array((int) $item->TypeID2, [3], true))
    @if($item->Desc)
        {!! $item->Desc !!}<br /><br />
    @endif
@endif

@if((int) $item->TypeID2 === 1 && (int) $item->TypeID3 === 13 && (int) $item->TypeID4 === 2)
    <span style="color:#efdaa4;">{{ __('Attachment:') }} {{ $item->ChildItemCount == 1 ? 'Able to equip' : 'Unable to equip' }}</span><br />
@endif

@if((int) $item->TypeID1 === 3 && in_array((int) $item->TypeID2, [1, 4], true) && (int) $item->TypeID3 !== 14 && ((int) $item->MaxMagicOptCount > 0 || ((int) $item->TypeID3 === 13 && (int) $item->TypeID4 === 4)) && (config('global.server.version') === 'vSRO' || (int) $item->TypeID2 !== 1 || !in_array((int) $item->TypeID3, [1, 2, 3, 4, 5, 6, 9, 10, 11, 12], true)))
    <span style="color:#efdaa4;">{{ __('Max. no. of magic options: :unit Unit', ['unit' => $item->MaxMagicOptCount]) }}</span><br />
@endif

@if((int) $item->TypeID2 === 1 && (int) $item->TypeID3 === 13)
    @if(isset($item->Gender) || isset($item->Country))
        <br />
        @isset($item->Gender){{ $item->Gender }}<br />@endisset
        @isset($item->Country){{ $item->Country }}<br />@endisset
    @endif
@endif

@if((int) $item->TypeID2 === 1 && (int) $item->TypeID3 === 14)
    @if($item->BlueInfo->whereStrict('TooltipType', 0)->isNotEmpty() || $item->BlueInfo->whereStrict('TooltipType', 1)->isNotEmpty())
        <br />
        @if($item->BlueInfo->whereStrict('TooltipType', 0)->isNotEmpty())
            <span style="color:#efdaa4;">{{ __('Basic Option') }}</span><br />
            @foreach($item->BlueInfo->whereStrict('TooltipType', 0) as $row)
                {{ $row->Desc }}<br />
            @endforeach
        @endif
        @if($item->BlueInfo->whereStrict('TooltipType', 1)->isNotEmpty())
            @if($item->BlueInfo->whereStrict('TooltipType', 0)->isNotEmpty())<br />@endif
            <span style="color:#efdaa4;">{{ __('Additional magic Option') }}</span><br />
            @foreach($item->BlueInfo->whereStrict('TooltipType', 1) as $row)
                <span style="color:#6ce675;">{{ $row->Desc }}</span><br />
            @endforeach
        @endif
        <br />
    @endif
@endif

@if(!config("global.item_stats_jid_{$data->jid}") || auth()->user()?->role?->is_admin)
    @if(!in_array((int) $item->TypeID2, [4], true) && !in_array((int) $item->TypeID3, [13, 14], true))
        @if(config('global.server.version') !== 'vSRO' && $item->MagParam1 >= 4611686018427387904)
            <span style="color:#ff2f51;font-weight:bold;">{{ __('You may not use normal Magic Stone') }}</span><br />

            @if($item->BlueInfo->isNotEmpty())
                <span style="color:#efdaa4;">{{ __('Wheels Count:') }} [{{ intval($item->MagParamNum - 1) }}]</span><br />
                <span style="color:#efdaa4;">{{ __('STR Count:') }} [{{ collect($item->BlueInfo)->where('MOptName128', 'MATTR_STR')->sum('Value') }}]</span><br />
                <span style="color:#efdaa4;">{{ __('INT Count:') }} [{{ collect($item->BlueInfo)->where('MOptName128', 'MATTR_INT')->sum('Value') }}]</span><br />
            @endif
        @endif
    @endif

    @if($item->BlueInfo->contains(fn ($row) => ! isset($row->TooltipType)))
        <br />
        @foreach($item->BlueInfo as $row)
            @continue(isset($row->TooltipType))
            <b style="color:#{{ in_array($row->MOptName128, ['MATTR_DEC_MAXDUR', 'MATTR_NOT_REPARABLE'], true) ? 'ff2f51' : '50cecd' }}">
                {{ $row->Desc }} @if($row->Percent !== null)(+{{ $row->Percent }}%)@endif
            </b><br />
        @endforeach
    @endif
@else
    <span style="color:#ff2f51">{{ __('Item details are restricted by User') }}</span><br />
@endif

@if((int) $item->TypeID2 === 1 && in_array((int) $item->TypeID3, [1, 2, 3, 4, 5, 6, 9, 10, 11, 12], true))
    @if(!$item->nOptValue)
        {{ __('Able to use Advanced elixir.') }}
    @else
        <b>{{ __('Advanced elixir is in effect') }} [+{{ $item->nOptValue }}]</b>
    @endif
@endif

@if((int) $item->TypeID2 === 1 && (int) $item->TypeID3 === 14)
    <br/><span style="color:#efdaa4;font-weight:bold;">{{ __('Awaken period') }}</span><br/>
    @isset($item->TimeEnd)
        {{ $item->TimeEnd }}<br/>
    @endisset
@endif

@if(in_array((int) $item->TypeID2, [3], true))
    @if($item->MaxStack)
        {{ __('Quantity') }} {{ $item->MaxStack }}<br/>
    @endif
@endif

@if(auth()->user()?->role?->is_admin && request()->routeIs('admin.characters.*', 'admin.guilds.*'))
    <br/><br/><span style="color:#efdaa4;">{{ __('GM info:') }}</span><br/>
    <span style="color:#ff2f51;">{{ __('ItemID:') }} {{ $item->ID64 }}</span><br/>
    <span style="color:#ff2f51;">{{ __('RefItemID:') }} {{ $item->RefItemID }}</span><br/>
    <span style="color:#ff2f51;">{{ __('Serial64:') }} {{ $item->Serial64 }}</span><br/>
@endif
