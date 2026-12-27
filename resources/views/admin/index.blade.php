@extends('admin.layouts.app')
@section('title', __('Dashboard'))

@section('content')
    <div>
        <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
            <h1 class="h2">Dashboard</h1>
        </div>

        <div class="row">
            <div class="col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <p>Total Accounts Registered</p>
                        <h2>{{ $userCount }}</h2>
                    </div>
                </div>
            </div>
            <div class="col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <p>Total In-game Characters</p>
                        <h2>{{ $charCount }}</h2>
                    </div>
                </div>
            </div>
            <div class="col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <p>Total Amount of Gold</p>
                        <h2>{{ number_format($totalGold , 0, ',')}}</h2>
                    </div>
                </div>
            </div>
            <div class="col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <p>Total Amount of Silk</p>
                        <h2>{{ number_format($totalSilk , 0, ',')}}</h2>
                    </div>
                </div>
            </div>
        </div>

        <div class="row my-4">
            <div class="col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <p>Online Players</p>
                        <h2>{{ $onlineCounter->onlinePlayer }}</h2>
                    </div>
                </div>
            </div>
            <div class="col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <p>Support tickets</p>
                        <h2>{{ $ticketCount }}</h2>
                    </div>
                </div>
            </div>
            <div class="col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <p>Votes</p>
                        <h2>{{ $voteCount }}</h2>
                    </div>
                </div>
            </div>
            <div class="col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <p>Donate <span class="text-muted small">(USD)</span></p>
                        <h2>${{ number_format($totalDonate, 2) }}</h2>
                    </div>
                </div>
            </div>
        </div>

        <div class="row my-4">
            <div class="col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <p>PHP Memory used</p>
                        <h4>{{ number_format($systemInfo->memoryUsage / 1024 / 1024, 2) }}M / {{ $systemInfo->memoryLimit }}</h4>
                    </div>
                </div>
            </div>
            <div class="col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <p>Disk Space</p>
                        <h4>{{ number_format($systemInfo->diskFree / 1024 / 1024 / 1024, 2) }}GB / {{ number_format($systemInfo->diskTotal / 1024 / 1024 / 1024, 2) }}GB</h4>
                    </div>
                </div>
            </div>
            <div class="col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <p>Laravel</p>
                        <h4>Debug: <span class="{{ $systemInfo->appDebug ? 'text-danger fw-semibold' : '' }}">{{ $systemInfo->appDebug ? 'true' : 'false' }}</span></h4>
                    </div>
                </div>
            </div>
            <div class="col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <p>Admins</p>
                        <h4>{{ $systemInfo->adminCount }}</h4>
                    </div>
                </div>
            </div>
        </div>

        <div class="row my-4">
            <div class="col-lg-6 mb-3 mb-lg-0">
                <div class="card h-100">
                    <div class="card-body">
                        <p class="mb-3">Job Statistics</p>
                        @foreach(['trader' => 'Traders', 'hunter' => 'Hunters', 'thief' => 'Thieves', 'none' => 'None'] as $type => $label)
                            <div class="mb-3">
                                <div class="d-flex justify-content-between mb-1">
                                    <span>{{ $label }}</span>
                                    <span>{{ $jobStats[$type]['count'] }} ({{ $jobStats[$type]['percentage'] }}%)</span>
                                </div>
                                <div class="progress" role="progressbar" aria-label="{{ $label }}" aria-valuenow="{{ $jobStats[$type]['percentage'] }}" aria-valuemin="0" aria-valuemax="100">
                                    <div class="progress-bar" style="width: {{ $jobStats[$type]['percentage'] }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-body">
                        <p class="mb-3">Race &amp; Gender Statistics</p>
                        @foreach(['chinese' => 'Chinese', 'europe' => 'Europe', 'male' => 'Male', 'female' => 'Female'] as $race => $label)
                            @if($race === 'male')
                                <hr class="my-3">
                            @endif
                            <div class="mb-3">
                                <div class="d-flex justify-content-between mb-1">
                                    <span>{{ $label }}</span>
                                    <span>{{ $raceGenderStats[$race]['count'] }} ({{ $raceGenderStats[$race]['percentage'] }}%)</span>
                                </div>
                                <div class="progress" role="progressbar" aria-label="{{ $label }}" aria-valuenow="{{ $raceGenderStats[$race]['percentage'] }}" aria-valuemin="0" aria-valuemax="100">
                                    <div class="progress-bar" style="width: {{ $raceGenderStats[$race]['percentage'] }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mt-3 mb-3 border-bottom">
            <h1 class="h2">iSRO-CMS Updates</h1>

            <div class="btn-toolbar mb-2 mb-md-0">
                <div class="btn-group me-2">
                    <a href="https://discord.gg/4MqzAHGU4e" target="_blank" class="btn btn-outline-warning">Join Discord</a>
                </div>
            </div>
        </div>

        <div class="row">
            <widgetbot
                server="1004443821570019338"
                channel="1374482240427528254"
                width="100%"
                height="600"
            ></widgetbot>
            <script src="https://cdn.jsdelivr.net/npm/@widgetbot/html-embed"></script>
        </div>
    </div>
@endsection
