@php
    $inventoryList = [
        6 => null,
        7 => null,
        0 => null,
        2 => null,
        1 => null,
        3 => null,
        4 => null,
        5 => null,
        9 => null,
        10 => null,
        11 => null,
        12 => null,
    ];

    if (isset($min) && isset($max)) {
        $inventoryList = [];

        for ($slot = $min; $slot <= $max; $slot++) {
            $inventoryList[$slot] = null;
        }
    }

    foreach ($inventorySetList as $inventorySlot) {
        $inventoryList[$inventorySlot->Slot] = $inventorySlot;
    }
@endphp

<h2 style="display: none">Inventory</h2>
<div class="table-responsive">
    <table class="table table-borderless table-inventory mx-auto mb-0">
        @php $i = 0; @endphp
        @foreach ($inventoryList as $inventorySlot)
            @if ($i === 0) <tr> @endif

            @if ($inventorySlot)
                <td>@include('pages.ranking.character.partials.inventory.item-details', ['item' => $inventorySlot])</td>
            @else
                <td>
                    <div class="sro-item-detail">
                        <div class="item"></div>
                        <div class="clearfix"></div>
                    </div>
                </td>
            @endif

            @if ($i === 1) </tr> @endif

            @php
                $i++;
                if ($i >= 2) $i = 0;
            @endphp
        @endforeach
    </table>
</div>
