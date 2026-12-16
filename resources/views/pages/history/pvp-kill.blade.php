@extends('layouts.full')
@section('title', __('Pvp Kills'))

@section('content')
    <section class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                    <tr>
                        <th>{{ __('Killer Name') }}</th>
                        <th>{{ __('Dead Name') }}</th>
                        <th>{{ __('Date') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($data as $row)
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
        </div>
    </section>
@endsection
