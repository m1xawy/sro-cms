<div class="sro-item-detail sro-item-slot-{{ $item->Slot }} {{ $item->ItemInfo->SoxType != 'Normal' ? 'sro-item-special' : '' }}">
    <div class="item" data-iteminfo="1">
        @if($item->ItemInfo->SoxType != 'Normal' && !in_array((int) $item->ItemInfo->TypeID2, [4], true))
            <img alt="" class="sro-item-special-seal" src="{{ asset('images/seal.gif') }}" />
        @endif
        <img alt="" src="{{ str_starts_with((string) $item->ImgPath, 'data:') ? $item->ImgPath : asset('SRO/Media/icon/'.$item->ImgPath) }}" @if(config("global.item_stats_jid_{$data->jid}") && !auth()->user()?->role?->is_admin) style="filter: blur(2px); z-index: 5" @endif>
        @if($item->Amount)
        <span class="amount" style="position: absolute; font-size: 9px">{{ $item->Amount }}</span>
        @endif
    </div>
    @if($item)
    <div class="info">
        @include('pages.ranking.character.partials.inventory.item-blues-whites', ['item' => $item->ItemInfo])
    </div>
    @endif
    <div class="clearfix"></div>
</div>
