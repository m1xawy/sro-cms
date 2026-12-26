@extends('layouts.full')
@section('title', __('Ranking'))

@section('content')
    <section class="card">
        <div class="card-body">
            <div class="row">
                <div class="card">
                    <div class="card-body">
                        <div class="row">
                            <div class="col-lg-6">
                                <div class="col">
                                    @if(isset($data->Crest))
                                        <img src="{{ route('ranking.guild.crest', ['bin' => $data->Crest]) }}" alt="" width="32" height="32">
                                    @endif

                                    <div class="d-inline-block align-middle">
                                        <h2 class="mb-0">{{ $data->Name }}</h2>
                                        <p class="text-muted mb-0">{{ __('Foundation Date:') }} <span class="">{{ date('d-m-Y', strtotime($data->FoundationDate)) }}</span></p>
                                    </div>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="row">
                                    <div class="col text-center">
                                        <h4 class="mb-0">{{ $data->LeaderName }}</h4>
                                        <p class="text-muted mb-0">{{ __('Leader') }}</p>
                                    </div>
                                    @if(config('ranking.extra.guild_item_points'))
                                        <div class="col text-center">
                                            <h4 class="mb-0">{{ $data->ItemPoint }}</h4>
                                            <p class="text-muted mb-0">{{ __('Item Points') }}</p>
                                        </div>
                                    @endif
                                    <div class="col text-center">
                                        <h4 class="mb-0">{{ $data->Lvl }}</h4>
                                        <p class="text-muted mb-0">{{ __('Level') }}</p>
                                    </div>
                                    <div class="col text-center">
                                        <h4 class="mb-0">{{ $data->TotalMembers }}</h4>
                                        <p class="text-muted mb-0">{{ __('Members') }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row mt-4">
                @include('pages.ranking.guild.partials.guild-members')
            </div>
            <div class="row mt-4">
                @include('pages.ranking.guild.partials.guild-alliances')
            </div>
        </div>
    </section>
@endsection
