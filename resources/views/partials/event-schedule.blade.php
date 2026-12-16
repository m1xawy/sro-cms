@if(config('widgets.event_schedule.enabled'))
    <aside class="card mb-4">
        <div class="card-header">
            {{ __('Event Schedule') }}
        </div>
        <div class="card-body">
            <ul class="list-unstyled">
                @foreach($eventSchedule as $row)
                    <li>
                        <span>{{ $row->name }}</span>
                        <span class="float-end">
                            @if($row->status)
                                <span class="text-success">{{ __('Active') }}</span>
                            @else
                                <span class="timerCountdown" id="idTimeCountdown_{{ $row->idx }}" data-time="{{ $row->timestamp }}"></span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    </aside>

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
@endif
