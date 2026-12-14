@if(config('widgets.item_drop.enabled'))
    <aside class="card mb-4">
        <div class="card-header">
            {{ __('Sox Drop') }}
        </div>
        <div class="card-body">
            <ul class="list-unstyled">
                @forelse($soxDrop as $row)
                    <li>
                        <p>
                            <img src="{{ asset('SRO/Media/icon/' . $row->ItemIcon . '.png') }}" alt="" width="32" height="32" class="">
                            @if(!empty($row->CharName16))
                                [<a href="{{ route('ranking.character.view', ['name' => $row->CharName16]) }}" class="text-decoration-none">{{ $row->CharName16 }}</a>]
                            @else
                                [{{ __('NoName') }}]
                            @endif
                            {{ __('has just obtained a') }}
                            [{{ $row->ItemName }}]
                            {{ __('The Item was obtained from:') }}
                            [{{ $row->MobName ?? $row->MobCode }}]
                            {{ \Carbon\Carbon::make($row->EventTime)->diffForHumans() }}
                        </p>
                        <hr>
                    </li>
                @empty
                    <p class="text-center">{{ __('No Records Found!') }}</p>
                @endforelse
            </ul>
        </div>
    </aside>
@endif
