@extends('layouts.full')
@section('title', __('Ranking'))

@section('content')
    <section class="card">
        <div class="card-body">
            <div id="ranking-tabs" class="d-block text-center mb-4">
                @foreach($config as $item)
                    @if($item->enabled)
                        <button type="button" class="btn btn-primary mb-1" data-link="{{ is_array($item->route) ? route($item->route['name'], $item->route['params'] ?? []) : route($item->route) }}">
                            {{ __($item->name) }}
                        </button>
                    @endif
                @endforeach
            </div>
            <div id="content-ranking">
                @if(request()->filled('search') || request()->filled('type'))
                    @if($type == 'guild')
                        @include('pages.ranking.ranking.guild')
                    @else
                        @include('pages.ranking.ranking.player')
                    @endif
                @else
                    <div class="text-center py-4">
                        <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>
                    </div>
                @endif
            </div>
        </div>
    </section>
@endsection
@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var contentRanking = document.getElementById('content-ranking');
            if (!contentRanking) {
                return;
            }

            var rankingButtons = document.querySelectorAll('#ranking-tabs [data-link]');
            var spinner = '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>';
            var errorHtml = '<div class="alert alert-danger text-center">Failed to load ranking.</div>';
            var requestTokens = { ranking: 0, job: 0 };

            function setActive(selector, activeButton) {
                document.querySelectorAll(selector).forEach(function (button) {
                    button.classList.remove('active');
                });

                if (activeButton) {
                    activeButton.classList.add('active');
                }
            }

            function loadRanking(url, target, key) {
                if (!target) {
                    return;
                }

                var token = ++requestTokens[key];
                target.innerHTML = spinner;

                fetch(url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                })
                    .then(function (res) {
                        if (!res.ok) {
                            throw new Error('Failed');
                        }

                        return res.text();
                    })
                    .then(function (html) {
                        if (token !== requestTokens[key]) {
                            return;
                        }

                        target.innerHTML = html;
                    })
                    .catch(function () {
                        if (token !== requestTokens[key]) {
                            return;
                        }

                        target.innerHTML = errorHtml;
                    });
            }

            rankingButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    setActive('#ranking-tabs [data-link]', button);
                    loadRanking(button.dataset.link, contentRanking, 'ranking');
                });
            });

            contentRanking.addEventListener('click', function (e) {
                var button = e.target.closest('[data-link-job]');
                if (!button) {
                    return;
                }

                e.preventDefault();
                setActive('#content-ranking [data-link-job]', button);
                loadRanking(button.dataset.linkJob, document.getElementById('content-ranking-job'), 'job');
            });

            var params = new URLSearchParams(window.location.search);
            var queryType = params.get('type') || '';
            var querySearch = params.get('search') || '';

            if (queryType !== '' || querySearch !== '') {
                var activeType = queryType === 'guild' ? 'guild' : 'player';
                var activeButton = null;

                rankingButtons.forEach(function (button) {
                    try {
                        var path = new URL(button.dataset.link, window.location.origin).pathname.replace(/\/$/, '');
                        if (path.endsWith('/ranking/' + activeType)) {
                            activeButton = button;
                        }
                    } catch (e) {
                        // Ignore malformed links.
                    }
                });

                setActive('#ranking-tabs [data-link]', activeButton);
            } else {
                var defaultButton = rankingButtons[0];
                if (defaultButton) {
                    defaultButton.click();
                } else {
                    contentRanking.innerHTML = '<div class="alert alert-warning text-center">No ranking is enabled.</div>';
                }
            }
        });
    </script>
@endpush
