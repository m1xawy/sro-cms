@extends('layouts.app')
@section('title', __('Voucher'))

@section('sidebar')
    @include('account.sidebar')
@stop

@section('content')
    <section class="card">
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            <div class="mb-3">
                <form method="POST" action="{{ route('account.voucher.redeem') }}">
                    @csrf

                    <div class="mb-3">
                        <label for="voucher_code" class="form-label">{{ __('Voucher Code:') }}</label>

                        <div class="input-group">
                            <input id="voucher_code" type="text" class="form-control @error('voucher_code') is-invalid @enderror" name="voucher_code" placeholder="Enter Voucher Code" required>
                            <button type="submit" class="btn btn-primary">{{ __('Redeem') }}</button>
                        </div>

                        @error('voucher_code')
                        <span class="invalid-feedback" role="alert">
                            <strong>{{ $message }}</strong>
                        </span>
                        @enderror
                    </div>
                </form>
            </div>

            <div class="mt-5">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Code</th>
                                <th>Amount</th>
                                <th>Type</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($data as $key => $row)
                                <tr>
                                    <td>{{ $key + 1 }}</td>
                                    <td>{{ $row->code }}</td>
                                    <td>{{ $row->amount }}</td>
                                    <td>{{ $row->type_name }}</td>
                                    <td>{{ $row->updated_at ? $row->updated_at->format('Y-m-d H:i:s') : 'N/N' }}</td>
                                    <td>
                                        @if($row->status === \App\Models\Voucher::STATUS_USED)
                                            <span class="text-success">{{ $row->status }}</span>
                                        @else
                                            <span class="text-muted">{{ $row->status }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td class="text-center" colspan="6">No Voucher card used.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
@endsection
