@extends('layouts.full')
@section('title', __('Character') . ' - ' .$data->CharName16)

@section('content')
    <section class="card">
        <div class="card-body">
            <div class="row">
                <div class="col-lg-6">
                    @if(config('global.server.version') === 'vSRO')
                        <img class="d-inline-block align-middle object-fit-cover rounded border" src="{{ asset('SRO/Media/icon/'.config('ranking.character_image_vsro')[$data->RefObjID]) }}" width="100" height="100" alt=""/>
                    @else
                        <img class="d-inline-block align-middle object-fit-cover rounded border" src="{{ asset('SRO/Media/icon/'.config('ranking.character_image')[$data->RefObjID]) }}" width="100" height="100" alt=""/>
                    @endif

                    <div class="d-inline-block align-middle">
                        <h3 class="m-0">{{ $data->CharName16 }}</h3>
                        <p class="m-0">{{ __('Item Points:') }} <span>{{ $data->ItemPoint }}</span></p>

                        @if(config('ranking.extra.character_build', false))
                            <ul class="list-unstyled d-flex mb-0">
                                @foreach($data->buildInfo as $key => $row)
                                    <li class="me-1">
                                        @if(isset(config('ranking.skill_mastery')[$row->MasteryID]))
                                            <span>{{ config('ranking.skill_mastery')[$row->MasteryID]['name'] }}</span> @if($key < count($data->buildInfo) - 1) / @endif
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @if(config('ranking.extra.character_buff', false))
                            <ul class="list-unstyled d-flex mb-0">
                                @foreach($data->buffInfo as $row)
                                    <li class="me-1">
                                        <img src="{{ asset('SRO/Media/icon/'.$row->UI_IconFile_PNG) }}" title="{{ $row->UI_SkillName }}" alt="" width="24" height="24">
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="row mt-5">
                        @if(config('ranking.extra.character_job', false))
                            @if($data->charJob->JobType > 0)
                                <div class="col">
                                    @if(config('global.server.version') === 'vSRO')
                                        <img class="d-inline-block align-middle" src="{{ asset(config('ranking.job_type_vsro')[$data->charJob->JobType]['image']) }}" width="50" height="" alt=""/>
                                    @else
                                        <img class="d-inline-block align-middle" src="{{ asset(config('ranking.job_type')[$data->charJob->JobType]['image']) }}" width="50" height="" alt=""/>
                                    @endif

                                    <div class="d-inline-block align-middle">
                                        @if(config('global.server.version') === 'vSRO')
                                            <p class="mb-0">{{ config('ranking.job_type_vsro')[$data->charJob->JobType]['name'] }}</p>
                                        @else
                                            <p class="mb-0">{{ config('ranking.job_type')[$data->charJob->JobType]['name'] }}</p>
                                        @endif
                                        <p class="mb-0">{{ __('Job Level:') }} <span>{{ $data->charJob->JobLevel ?? $data->charJob->Level }}</span></p>
                                    </div>
                                </div>
                            @endif
                        @endif
                        <div class="col">
                            <p class="mb-0">{{ __('Health:') }} <span>{{ $data->HP }}</span></p>
                            <p class="mb-0">{{ __('Mana:') }} <span>{{ $data->MP }}</span></p>
                        </div>
                        <div class="col">
                            <p class="mb-0">{{ __('Strength:') }} <span>{{ $data->Strength }}</span></p>
                            <p class="mb-0">{{ __('Intellect:') }} <span>{{ $data->Intellect }}</span></p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row mt-3">
                <div class="col-lg-6 d-flex flex-column">
                    <ul class="nav nav-tabs" id="myTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="info-tab" data-bs-toggle="tab" data-bs-target="#info-tab-pane" type="button" role="tab" aria-controls="info-tab-pane" aria-selected="true">{{ __('Information') }}</button>
                        </li>
                        @if(config('ranking.extra.character_global_history'))
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="global-tab" data-bs-toggle="tab" data-bs-target="#global-tab-pane" type="button" role="tab" aria-controls="global-tab-pane" aria-selected="false">{{ __('Global Chat') }}</button>
                            </li>
                        @endif
                        @if(config('ranking.extra.character_unique_history'))
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="unique-tab" data-bs-toggle="tab" data-bs-target="#unique-tab-pane" type="button" role="tab" aria-controls="unique-tab-pane" aria-selected="false">{{ __('Unique Kills') }}</button>
                            </li>
                        @endif
                        @if(config('ranking.extra.character_job_kill'))
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="job-tab" data-bs-toggle="tab" data-bs-target="#job-tab-pane" type="button" role="tab" aria-controls="job-tab-pane" aria-selected="false">{{ __('Job Kills') }}</button>
                            </li>
                        @endif
                        @if(config('ranking.extra.character_pvp_kill'))
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="pvp-tab" data-bs-toggle="tab" data-bs-target="#pvp-tab-pane" type="button" role="tab" aria-controls="pvp-tab-pane" aria-selected="false">{{ __('Pvp Kills') }}</button>
                            </li>
                        @endif
                        @if(config('widgets.custom.owned_titles.enabled'))
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="titles-tab" data-bs-toggle="tab" data-bs-target="#titles-tab-pane" type="button" role="tab" aria-controls="titles-tab-pane" aria-selected="false">{{ __('Owned Titles') }}</button>
                            </li>
                        @endif
                    </ul>
                    <div class="tab-content" id="myTabContent">
                        <div class="tab-pane fade show active" id="info-tab-pane" role="tabpanel" aria-labelledby="info-tab" tabindex="0">
                            @include('pages.ranking.character.partials.character-information')
                        </div>
                        <div class="tab-pane fade" id="global-tab-pane" role="tabpanel" aria-labelledby="global-tab" tabindex="0">
                            @include('pages.ranking.character.partials.character-global-history')
                        </div>
                        <div class="tab-pane fade" id="unique-tab-pane" role="tabpanel" aria-labelledby="unique-tab" tabindex="0">
                            @include('pages.ranking.character.partials.character-unique-history')
                        </div>
                        <div class="tab-pane fade" id="job-tab-pane" role="tabpanel" aria-labelledby="job-tab" tabindex="0">
                            @include('pages.ranking.character.partials.character-job-kill')
                        </div>
                        <div class="tab-pane fade" id="pvp-tab-pane" role="tabpanel" aria-labelledby="pvp-tab" tabindex="0">
                            @include('pages.ranking.character.partials.character-pvp-kill')
                        </div>
                        <div class="tab-pane fade" id="titles-tab-pane" role="tabpanel" aria-labelledby="titles-tab" tabindex="0">
                            @include('partials.character-owned-titles', ['Limit' => 5, 'CharID' => $data->CharID])
                        </div>
                    </div>
                </div>
                <div class="col-lg-6 d-flex">
                    <div class="card mt-3 w-100">
                        <div id="display-inventory" class="card-body position-relative d-flex flex-column">
                            <div id="display-inventory-layer" class="position-relative z-2 flex-grow-1 d-flex flex-column justify-content-center">
                                <div id="display-inventory-set" class="w-100">
                                    @include('pages.ranking.character.partials.inventory.inventory-view', ['inventorySetList' => $data->getCharInventorySet()])
                                </div>
                                @if(config('global.server.version') !== 'vSRO')
                                    <div id="display-inventory-job" class="position-absolute top-0 start-0 w-100 h-100 d-flex flex-column justify-content-center d-none">
                                        @include('pages.ranking.character.partials.inventory.inventory-job-view', ['inventoryJobList' => $data->charInventoryJob])
                                    </div>
                                @endif
                                <div id="display-inventory-avatar" class="position-absolute top-0 start-0 w-100 h-100 d-flex flex-column justify-content-center d-none">
                                    @include('pages.ranking.character.partials.inventory.inventory-avatar-view', ['inventoryAvatarList' => $data->charInventoryAvatar])
                                </div>
                            </div>

                            <canvas id="char-viewer-canvas" class="position-absolute top-0 start-0 w-100 h-100" aria-label="3D character view" tabindex="0" data-auto-rotate="false"></canvas>

                            <div class="d-flex justify-content-center gap-2 mt-auto position-relative z-1">
                                <button type="button" class="btn btn-secondary active" data-inventory-tab="set" aria-pressed="true">{{ __('Set') }}</button>
                                <button type="button" class="btn btn-secondary" data-inventory-tab="avatar" aria-pressed="false">{{ __('Avatar') }}</button>
                                @if(config('global.server.version') !== 'vSRO')
                                    <button type="button" class="btn btn-secondary" data-inventory-tab="job" aria-pressed="false">{{ __('Job') }}</button>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@push('styles')
    <style>
        .sro-item-detail {
            background: url("{{ asset('images/slot.png') }}") no-repeat center center;
            width: 38px;
            margin: 0 auto;
        }
        .sro-item-detail.sro-item-special .sro-item-special-seal {
            z-index: 4;
        }
        .sro-item-detail .item {
            width: 32px;
            height: 32px;
            float: left;
            margin: 3px;
            position: relative;
        }
        .sro-item-detail .item > img {
            position: absolute;
        }
        .sro-item-detail .item .amount {
            background: rgba(50, 50, 50, 0.5);
            padding: 1px 2px;
            float: left;
            font-size: 11px;
        }
        .sro-item-detail .info {
            display: none;
        }
        .sro-item-detail .tooltip {
            position: fixed;
            z-index: 999;
            width: 300px;
            min-height: 200px;
            padding: 6px;
            background: rgba(28, 30, 52, 0.8);
            border: 1px solid #808bba;
            border-radius: 5px;
            color: #fff;
            text-align: left !important;
            font-size: 12px;
            line-height: 15px;
            visibility: hidden;
            opacity: 0;
            transition: opacity 0.3s;
        }
        .sro-item-detail:hover .tooltip {
            visibility: visible;
            opacity: 1;
        }
        .table.table-inventory td,
        .table.table-inventory th {
            padding: 4px;
            background: none !important;
            border: none !important;
        }
        #char-viewer-canvas:focus-visible {
            outline: 2px solid #fff;
            outline-offset: 2px;
            box-shadow: 0 0 0 4px rgba(0, 0, 0, 0.6);
        }
        #display-inventory #display-inventory-layer {
            pointer-events: none;
        }
        #display-inventory #display-inventory-layer .sro-item-detail {
            pointer-events: auto;
        }
    </style>
@endpush

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-iteminfo]').forEach(el => {
                const info = el.parentElement.querySelector('.info');

                if (info.innerHTML === '') return;

                const tip = document.createElement('div');
                tip.classList.add('tooltip');
                tip.innerHTML = info.innerHTML;

                el.appendChild(tip);

                el.addEventListener('mousemove', e => {
                    const gap = 15;
                    const margin = 8;
                    tip.style.maxHeight = `${Math.max(120, window.innerHeight - margin * 2)}px`;
                    tip.style.maxWidth = `${Math.max(160, window.innerWidth - margin * 2)}px`;
                    tip.style.overflowY = 'auto';
                    const width = tip.offsetWidth;
                    const height = tip.offsetHeight;

                    let left = el.hasAttribute('tip-left') ? e.clientX - width - gap : e.clientX + gap;
                    let top = el.hasAttribute('tip-top') ? e.clientY - height : e.clientY;
                    const maxLeft = Math.max(margin, window.innerWidth - width - margin);
                    const maxTop = Math.max(margin, window.innerHeight - height - margin);

                    left = Math.min(Math.max(left, margin), maxLeft);
                    top = Math.min(Math.max(top, margin), maxTop);

                    tip.style.left = `${left}px`;
                    tip.style.top = `${top}px`;
                });
            });
        });
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const tabs = document.querySelectorAll('[data-inventory-tab]');
            if (!tabs.length) return;

            const showPanel = (type) => {
                tabs.forEach((tab) => {
                    const panelType = tab.dataset.inventoryTab;
                    const active = panelType === type;
                    const panel = document.getElementById('display-inventory-' + panelType);

                    tab.classList.toggle('active', active);
                    tab.setAttribute('aria-pressed', active);
                    panel?.classList.toggle(panelType === 'set' ? 'invisible' : 'd-none', !active);
                });
            };

            tabs.forEach((tab) => tab.addEventListener('click', () => showPanel(tab.dataset.inventoryTab)));
        });
    </script>

    <script>
        window.CHAR_VIEWER_DATA = {!! json_encode([
        'zoom' => 1,
        'avatarView' => false,
        'clientUrl' => '/SRO',
        'base' => $data->getChar3D,
        'refObjID' => (int) $data->RefObjID,
        'equipment' => collect($data->getCharInventorySet())
            ->map(fn (object $item): array => [
                'slot' => (int) ($item->Slot ?? 0),
                'bsr' => $item->ItemInfo?->AssocFileObj128,
                'code' => $item->ItemInfo?->CodeName128,
                'level' => (int) ($item->ItemInfo?->OptLevel ?? 0),
            ])
            ->filter(fn (array $item): bool => filled($item['bsr']))
            ->values()
            ->all(),
        'avatar' => collect($data->charInventoryAvatar)
            ->map(fn (object $item): array => [
                'slot' => (int) ($item->Slot ?? 0),
                'bsr' => $item->ItemInfo?->AssocFileObj128,
                'code' => $item->ItemInfo?->CodeName128,
                'level' => (int) ($item->ItemInfo?->OptLevel ?? 0),
            ])
            ->filter(fn (array $item): bool => filled($item['bsr']))
            ->values()
            ->all(),
    ]) !!};
    </script>

    <script type="module" src="{{ asset('js/char-viewer.js') }}?v={{ filemtime(public_path('js/char-viewer.js')) }}"></script>
@endpush

