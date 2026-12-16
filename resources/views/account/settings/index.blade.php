@extends('layouts.app')
@section('title', __('Settings'))

@section('sidebar')
    @include('account.sidebar')
@stop

@section('content')
    <div class="mb-4">
        @include('account.settings.profile-information')
    </div>
    <div class="mb-4">
        @include('account.settings.update-password')
    </div>
    @if(config('global.server.version') !== 'vSRO')
        <div class="mb-4">
            @include('account.settings.secondary-password')
        </div>
    @endif
    <div class="mb-4">
        @include('account.settings.general')
    </div>
@endsection
