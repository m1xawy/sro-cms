@extends('layouts.full')
@section('title', __('Advanced Unique Tracker'))

@section('content')
    <section class="card">
        <div class="card-body">
            <div class="row">
                @foreach($data as $key => $row)
                    <div class="col-lg-4">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h3>
                                    <img src="{{ asset(config('ranking.uniques')[$key]['image']) }}" alt=""/>
                                    {{ config('ranking.uniques')[$key]['name'] }}
                                </h3>
                                <small>{{ __('Last 5 Killers') }}</small>
                            </div>
                            <div class="card-body" style="min-height: 253px;">
                                <table class="table">
                                    <thead>
                                    <tr>
                                        <th>{{ __('#') }}</th>
                                        <th>{{ __('Character') }}</th>
                                        <th>{{ __('Kills') }}</th>
                                        <th>{{ __('Points') }}</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @foreach($row as $i => $row)
                                        <tr>
                                            <td>{{ $i + 1 }}</td>
                                            <td>
                                                <a href="{{ route('ranking.character.view', ['name' => $row->CharName16]) }}" class="text-decoration-none">{{ $row->CharName16 }}</a>
                                            </td>
                                            <td>{{ $row->Kills }}</td>
                                            <td>{{ $row->Points }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endsection
