@if(config('ranking.extra.character_unique_history', false))
<div class="table-responsive">
    <table class="table">
        <thead>
            <tr>
                <th>{{ __('Unique Name') }}</th>
                <th>{{ __('Kills') }}</th>
                <th>{{ __('Points') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($data->uniqueHistory as $row)
                <tr>
                    <td>{{ $row->Name }}</td>
                    <td>{{ $row->Kills }}</td>
                    <td>+{{ $row->Points }}</td>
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
