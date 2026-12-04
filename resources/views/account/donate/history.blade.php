@extends('layouts.app')
@section('title', __('Donate History'))

@section('sidebar')
    @include('account.sidebar')
@stop

@section('content')
    <section class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                    <tr>
                        <th>{{ __('Name') }}</th>
                        <th>{{ __('Remained') }}</th>
                        <th>{{ __('Changed') }}</th>
                        <th>{{ __('Type') }}</th>
                        <th>{{ __('Date') }}</th>
                        <th>{{ __('Status') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($data as $row)
                        <tr>
                            <td>
                                @if(config('global.server.version') === 'vSRO')
                                    <span class="">{{ $row->OrderNumber }}</span>
                                @else
                                    @if($row->PTInvoiceID)
                                        <img src="{{ asset('ingame/webmall/images/'.$row->CPItemCode.'.jpg') }}" alt="" width="32" height="32" class="">
                                        {{ $row->CPItemName }}
                                    @else
                                        <span class="">{{ __('NoName') }}</span>
                                    @endif
                                @endif
                            </td>
                            <td>{{ config('global.server.version') === 'vSRO' ? $row->Silk_Remain : $row->RemainedSilk }}</td>
                            <td>{{ config('global.server.version') === 'vSRO' ? $row->Silk_Offset : $row->ChangedSilk }}</td>
                            <td>
                                @if(config('global.server.version') === 'vSRO')
                                    {{ match ((int) $row->Silk_Type) { 1 => __('Gift'), 2 => __('Point'), default => __('Normal') } }}
                                @else
                                    {{ ($row->SilkType == 3) ? __('Premium') : __('Normal') }}
                                @endif
                            </td>
                            <td>
                                @if(config('global.server.version') === 'vSRO')
                                    {{ \Carbon\Carbon::make($row->RegDate)->format('Y-m-d H:i:s') }}
                                @else
                                    {{ \Carbon\Carbon::make($row->ChangeDate)->format('Y-m-d H:i:s') }}
                                @endif
                            </td>
                            <td>
                                @if(config('global.server.version') === 'vSRO')
                                    Y
                                @else
                                    {{ $row->AvailableStatus }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center">{{ __('No Records Found!') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>

                {{ $data->links('pagination::bootstrap-5') }}
            </div>
        </div>
    </section>
@endsection
