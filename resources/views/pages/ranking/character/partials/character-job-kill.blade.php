@if(config('ranking.extra.character_job_kill', false))
<div class="table-responsive">
    <table class="table">
        <thead>
            <tr>
                <th>{{ __('Killer') }}</th>
                <th>{{ __('Dead') }}</th>
                <th>{{ __('Time') }}</th>
            </tr>
        </thead>
        <tbody>
        @forelse($data->jobKill as $row)
            <tr>
                <td>
                    @if(!empty($row->CharName16))
                        <a href="{{ route('ranking.character.view', ['name' => $row->CharName16]) }}" class="text-decoration-none">{{ $row->CharName16 }}</a>
                    @else
                        <span>{{ __('NoName') }}</span>
                    @endif
                </td>
                <td>
                    @if(!empty($row->DeadCharName16))
                        <a href="{{ route('ranking.character.view', ['name' => $row->DeadCharName16]) }}" class="text-decoration-none">{{ $row->DeadCharName16 }}</a>
                    @else
                        <span>{{ __('NoName') }}</span>
                    @endif
                </td>
                <td>{{ \Carbon\Carbon::make($row->EventTime)->diffForHumans() }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="3" class="text-center">{{ __('No Records Found!') }}</td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>
@endif
