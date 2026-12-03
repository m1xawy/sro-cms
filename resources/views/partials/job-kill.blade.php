@if(config('widgets.job_kill.enabled'))
    <aside class="card mb-4">
        <div class="card-header">
            {{ __('Job Kills') }}
        </div>
        <div class="card-body">
            <ul class="list-unstyled">
                @forelse($jobKills as $row)
                    <li>
                        <p>
                            @if($row->CharName16)
                                <a href="{{ route('ranking.character.view', ['name' => $row->CharName16]) }}" class="text-decoration-none">{{ $row->CharName16 }}</a>
                            @endif
                            {{ __('Has killed:') }}
                            @if($row->DeadCharName16)
                                <a href="{{ route('ranking.character.view', ['name' => $row->DeadCharName16]) }}" class="text-decoration-none">{{ $row->DeadCharName16 }}</a>
                            @endif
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
