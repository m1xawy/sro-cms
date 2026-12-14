@extends('layouts.fluid')
@section('title', __('Home'))

@section('breadcrumb')
    @include('partials.carousel')
@stop

@section('content')
    <div class="row my-3">
        <div class="col-lg-3">
            @include('layouts.sidebar')
        </div>

        <div class="col-lg-6">
            @forelse($data as $row)
                <div class="card">
                    @if($row->image)
                        <img src="{{ $row->image }}" class="card-img-top object-fit-cover" alt="..." style="height: 200px;">
                    @else
                        <div class="bg-secondary" style="height: 200px;"></div>
                    @endif
                    <div class="card-body">
                        <div class="small mb-2">
                            <span class="badge text-bg-{{ match($row->category) {'news' => 'warning', 'update' => 'primary', 'event' => 'success', default => 'warning'} }}">{{ ucfirst($row->category) }}</span>
                            {{ $row->published_at->format("M j, Y") }}
                        </div>
                        <a href="{{ route('news.show', ['slug' => $row->slug]) }}" class="text-decoration-none">
                            <h3 class="card-title fw-bold h5">{{ $row->title }}</h3>
                        </a>
                        <div class="card-text">{!! $row->content !!}</div>
                        <a href="{{ route('news.show', ['slug' => $row->slug]) }}" class="text-decoration-none mt-4">Read More →</a>
                    </div>
                </div>
            @empty
                <div class="col-12">
                    <div class="alert alert-danger text-center mb-0" role="alert">{{ __('No Posts Available!') }}</div>
                </div>
            @endforelse
        </div>

        <div class="col-lg-3">
            @include('layouts.sidebar-right')
        </div>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" crossorigin="anonymous">
@endpush

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var el = document.getElementById('idTimerClock');
            if (!el) return;

            var serverTime = new Date();
            var parts = '{{ date('H:i:s') }}'.split(':');
            serverTime.setHours(parts[0], parts[1], parts[2], 0);
            var offset = serverTime - new Date();

            function pad(n) { return n < 10 ? '0' + n : '' + n; }

            function tick() {
                var now = new Date(new Date() + offset);
                el.textContent = pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds());
            }

            tick();
            setInterval(tick, 1000);
        });
    </script>
@endpush
