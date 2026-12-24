<div class="sro-item-detail sro-item-slot-{{ $item->Slot }} {{ $item->SoxType ? 'sro-item-special' : '' }}">
    <div class="item" data-iteminfo="1">
        @if($item->SoxType && !in_array((int) $item->TypeID2, [4], true))
            <img class="sro-item-special-seal" src="{{ asset('images/seal.gif') }}" alt="" />
        @endif
        <img src="{{ asset('icon/'.$item->Icon) }}" alt="" @if(config("global.item_stats_jid_{$data->jid}") && !auth()->user()?->role?->is_admin) style="filter: blur(2px); z-index: 5" @endif>
        @if($item->MaxStack)
            <span class="amount" style="position: absolute; font-size: 9px">{{ $item->MaxStack }}</span>
        @endif
    </div>
    @if($item)
        <div class="info">
            @include('pages.ranking.character.partials.inventory.item-blues-whites', ['item' => $item])
        </div>
    @endif
    <div class="clearfix"></div>
</div>
