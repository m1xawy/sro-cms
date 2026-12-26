@extends('admin.layouts.app')
@section('title', __('View Guild'))

@section('content')
    <div>
        <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
            <h1 class="h2">View Guild</h1>
        </div>

        <div class="row">
            <div class="col-lg-8">
                <div class="card p-0 mb-4">
                    <div class="card-header">
                        <h4 class="text-center">Guild Storage</h4>
                    </div>

                    <div class="card-body">
                        <div id="display-storage" class="p-3 d-flex flex-column justify-content-center align-items-center">
                            @include('pages.ranking.character.partials.inventory.inventory-view', ['inventorySetList' => $data->guildStorageItems, 'min' => 0, 'max' => 209])
                        </div>
                    </div>
                </div>

                <div class="card p-0">
                    <div class="card-header">
                        <h4 class="text-center">Guild Details</h4>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive" style="min-height: auto !important;">
                            <table class="table table-striped">
                                <tbody>
                                <tr>
                                    <th scope="row">GuildID</th>
                                    <td>{{ $data->ID }}</td>
                                </tr>
                                <tr>
                                    <th scope="row">GuildName</th>
                                    <td>
                                        @if($data->Crest)
                                            <img src="{{ route('ranking.guild.crest', ['bin' => $data->Crest]) }}" alt="" width="24" height="24">
                                        @endif
                                        <a href="{{ route('ranking.guild.view', ['name' => $data->Name]) }}" target="_blank" class="text-decoration-none">
                                            {{ $data->Name }}
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640">
                                                <path fill="currentColor" d="M384 64C366.3 64 352 78.3 352 96C352 113.7 366.3 128 384 128L466.7 128L265.3 329.4C252.8 341.9 252.8 362.2 265.3 374.7C277.8 387.2 298.1 387.2 310.6 374.7L512 173.3L512 256C512 273.7 526.3 288 544 288C561.7 288 576 273.7 576 256L576 96C576 78.3 561.7 64 544 64L384 64zM144 160C99.8 160 64 195.8 64 240L64 496C64 540.2 99.8 576 144 576L400 576C444.2 576 480 540.2 480 496L480 416C480 398.3 465.7 384 448 384C430.3 384 416 398.3 416 416L416 496C416 504.8 408.8 512 400 512L144 512C135.2 512 128 504.8 128 496L128 240C128 231.2 135.2 224 144 224L224 224C241.7 224 256 209.7 256 192C256 174.3 241.7 160 224 160L144 160z"/>
                                            </svg>
                                        </a>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">Leader</th>
                                    <td>{{ $data->LeaderName ?? __('None') }}</td>
                                </tr>
                                <tr>
                                    <th scope="row">Level</th>
                                    <td>{{ $data->Lvl }}</td>
                                </tr>
                                <tr>
                                    <th scope="row">Members</th>
                                    <td>{{ $data->TotalMembers }}</td>
                                </tr>
                                <tr>
                                    <th scope="row">Item Points</th>
                                    <td>{{ $data->ItemPoint }}</td>
                                </tr>
                                <tr>
                                    <th scope="row">Gathered SP</th>
                                    <td>{{ number_format($data->GatheredSP, 0, ',') }}</td>
                                </tr>
                                <tr>
                                    <th scope="row">Gold</th>
                                    <td>{{ number_format($data->Gold, 0, ',') }}</td>
                                </tr>
                                <tr>
                                    <th scope="row">Foundation Date</th>
                                    <td>{{ $data->FoundationDate ? $data->FoundationDate->format('Y-m-d H:i') : __('None') }}</td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card p-0 mt-4">
                    <div class="card-header">
                        <h4 class="text-center">Guild Members</h4>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive" style="min-height: auto !important;">
                            <table class="table table-striped table-sm align-middle">
                                <thead>
                                <tr>
                                    <th scope="col">ID</th>
                                    <th scope="col">Character</th>
                                    <th scope="col">Level</th>
                                    <th scope="col">GB Donation</th>
                                    <th scope="col">Authority</th>
                                    <th scope="col">Permissions</th>
                                    <th scope="col">Join Date</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($members as $row)
                                    <tr>
                                        <td>{{ $row->CharID }}</td>
                                        <td>
                                            <a href="{{ route('admin.characters.view', $row->CharID) }}" class="text-decoration-none">
                                                {{ $row->CharName }}
                                            </a>
                                        </td>
                                        <td>{{ $row->CharLevel }}</td>
                                        <td>{{ number_format($row->GP_Donation, 0, ',') }}</td>
                                        <td>{{ $row->authority_name ?? __('Member') }}</td>
                                        <td>
                                            @foreach($row->permission_names as $permission)
                                                <span class="badge text-bg-secondary">{{ $permission }}</span>
                                            @endforeach
                                        </td>
                                        <td>{{ $row->JoinDate ? $row->JoinDate->format('Y-m-d') : __('None') }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center">No Records Found!</td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4" id="guild-sidebar">
                <div class="card p-0 mb-4">
                    <div class="card-header">
                        <h4 class="text-center">Guild Notice</h4>
                    </div>
                    <div class="card-body">
                        <h6 class="text-muted">{{ __('Title') }}</h6>
                        <p>{{ $data->MasterCommentTitle ?: __('None') }}</p>

                        <h6 class="text-muted mt-3">{{ __('Message') }}</h6>
                        <p class="mb-0 text-break" style="white-space: pre-line;">{{ $data->MasterComment ?: __('None') }}</p>
                    </div>
                </div>

                <div class="card p-0 mb-4">
                    <div class="card-header">
                        <h4 class="text-center">Unions</h4>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive" style="min-height: auto !important;">
                            <table class="table table-striped table-sm align-middle">
                                <thead>
                                <tr>
                                    <th scope="col">GuildName</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($data->alliance as $row)
                                    <tr>
                                        <td>
                                            <a href="{{ route('admin.guilds.view', $row->ID) }}" class="text-decoration-none">
                                                {{ $row->Name }}
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="1" class="text-center">No Records Found!</td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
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
        #display-storage .page-grid {
            width: 268px;
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 8px;
            margin-bottom: 20px;
        }
        #display-storage .page-hidden {
            display: none !important;
        }
        #display-storage .page-arrows {
            text-align: center;
            margin-top: 15px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
        }
        #display-storage .page-arrows button {
            font-size: 16px;
        }
        #display-storage .page-number {
            font-size: 16px;
            font-weight: bold;
            padding: 6px 12px;
            background: none;
            border: 1px solid var(--bs-card-border-color);
            border-radius: 6px;
            min-width: 40px;
            text-align: center;
        }
        #display-storage .sro-item-detail {
            width: 38px;
            height: 38px;
            margin: 0 auto;
        }
    </style>
@endpush

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const container = document.getElementById('display-storage');
            if (!container) return;

            const itemElements = Array.from(container.querySelectorAll('.sro-item-detail'));

            const remainingItems = itemElements.slice(0);

            const tableWrapper = container.querySelector('.table-responsive');
            if (tableWrapper) tableWrapper.remove();

            const itemsPerPage = 30;
            const totalPages = Math.ceil(remainingItems.length / itemsPerPage);
            const pages = [];
            let currentPage = 0;

            for (let i = 0; i < totalPages; i++) {
                const pageDiv = document.createElement('div');
                pageDiv.classList.add('page-grid');
                if (i !== 0) pageDiv.classList.add('page-hidden');

                const chunk = remainingItems.slice(i * itemsPerPage, (i + 1) * itemsPerPage);
                chunk.forEach(item => pageDiv.appendChild(item));

                container.appendChild(pageDiv);
                pages.push(pageDiv);
            }

            if (!pages.length) return;

            const arrowContainer = document.createElement('div');
            arrowContainer.className = 'page-arrows';

            const prevBtn = document.createElement('button');
            prevBtn.innerHTML = '◀';
            prevBtn.className = 'btn btn-primary';

            const pageNumber = document.createElement('span');
            pageNumber.className = 'page-number';
            pageNumber.textContent = `${currentPage + 1}`;

            const nextBtn = document.createElement('button');
            nextBtn.innerHTML = '▶';
            nextBtn.className = 'btn btn-primary';

            function updatePage(newPage) {
                if (newPage < 0 || newPage >= totalPages) return;
                pages[currentPage].classList.add('page-hidden');
                pages[newPage].classList.remove('page-hidden');
                currentPage = newPage;
                pageNumber.textContent = `${currentPage + 1}`;
            }

            prevBtn.addEventListener('click', () => updatePage(currentPage - 1));
            nextBtn.addEventListener('click', () => updatePage(currentPage + 1));

            arrowContainer.appendChild(prevBtn);
            arrowContainer.appendChild(pageNumber);
            arrowContainer.appendChild(nextBtn);
            container.appendChild(arrowContainer);
        });
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-iteminfo]').forEach(el => {
                const info = el.parentElement.querySelector('.info');

                if (!info || info.innerHTML === '') return;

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
@endpush
