@extends('layouts.full')
@section('title', __('Event Times'))

@section('content')
    <section class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('ID') }}</th>
                            <th>{{ __('Event Name') }}</th>
                            <th>{{ __('Remaining Time') }}</th>
                            <th>{{ __('Duration') }}</th>
                            <th>{{ __('Status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($data as $row)
                            <tr>
                                <td>{{ $row->idx }}</td>
                                <td>{{ $row->name }}</td>
                                <td>
                                    <span class="timerCountdown" id="idTimeCountdown_{{ $row->idx }}" data-time="{{ $row->timestamp + ($row->status ? $row->duration : 0) }}"></span>
                                </td>
                                <td>{{ Carbon\CarbonInterval::seconds($row->duration)->cascade()->forHumans() }}</td>
                                <td>
                                    @if($row->status)
                                        <span class="text-success">{{ __('Active') }}</span>
                                    @else
                                        <span class="text-warning">{{ __('Planned') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endsection
@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var timers = Array.prototype.map.call(document.querySelectorAll('.timerCountdown'), function (el) {
                return { el: el, end: Number(el.dataset.time) };
            }).filter(function (timer) {
                return Number.isFinite(timer.end);
            });

            if (!timers.length) {
                return;
            }

            function pad(n) {
                return n < 10 ? '0' + n : '' + n;
            }

            function tick() {
                var now = Math.round(Date.now() / 1000);
                var running = false;

                timers.forEach(function (timer) {
                    var left = timer.end - now;

                    if (left <= 0) {
                        timer.el.textContent = '00:00:00';
                        return;
                    }

                    running = true;

                    var days = Math.floor(left / 86400);
                    var hours = Math.floor((left % 86400) / 3600);
                    var minutes = Math.floor((left % 3600) / 60);
                    var seconds = left % 60;

                    timer.el.textContent = days > 0
                        ? days + 'd ' + pad(hours) + ':' + pad(minutes) + ':' + pad(seconds)
                        : pad(hours) + ':' + pad(minutes) + ':' + pad(seconds);
                });

                return running;
            }

            if (tick()) {
                var interval = setInterval(function () {
                    if (!tick()) {
                        clearInterval(interval);
                    }
                }, 1000);
            }
        });
    </script>
@endpush
