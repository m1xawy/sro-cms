@extends('layouts.app')
@section('title', __('Donate'))

@section('sidebar')
    @include('account.sidebar')
@stop

@section('content')
    <section class="card">
        <div class="card-body">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(collect($data)->filter(fn ($row) => is_array($row) && !empty($row['enabled']))->isNotEmpty())
                <h5 class="mt-0">Choose Payment Method</h5>
                <div class="row">
                    @foreach(collect($data)->filter(fn ($row) => is_array($row) && !empty($row['enabled'])) as $key => $row)
                        <div class="col">
                            <div class="card h-100 {{ $loop->first ? 'selected' : '' }}" role="button" data-method="{{ $key }}">
                                <img src="{{ asset($row['image']) }}" class="card-img-top object-fit-contain p-2" height="50" alt="{{ $row['name'] }}">
                                <div class="card-body text-center p-2">
                                    <strong>{{ $row['name'] }}</strong>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <h5 class="mt-5">Select Package</h5>
                <div id="content-donate">
                    @foreach(collect($data)->filter(fn ($row) => is_array($row) && !empty($row['enabled'])) as $key => $row)
                        @include('account.donate.' . $key, ['data' => $data[$key]])
                        @break
                    @endforeach
                </div>

                <div id="details-section">
                    <h5 class="mt-5">Order Details</h5>
                    <div id="content-donate-details">
                        <form id="donate-form" method="POST">
                            @csrf
                            <input type="hidden" name="price" value="0">
                            <hr>
                            <p class="package-name text-muted mb-0 mt-2">Select a package</p>
                            <p class="package-type mb-0 small">Type: Premium Silk</p>
                            <p class="package-price mb-0">Total amount: 0 USD</p>
                            <hr>
                            <button type="submit" class="btn w-100 btn-primary" disabled>{{ __('Buy Now') }}</button>
                        </form>
                    </div>
                </div>
            @else
                <div class="alert alert-danger mb-0">
                    {{ __('All donation methods are currently disabled.') }}
                </div>
            @endif
        </div>
    </section>
@endsection
@push('styles')
    <style>
        .card[data-method].selected, .card[data-price].selected {
            border: 1px solid #0d6efd;
        }
        .card[data-method]:hover, #content-donate .card:hover {
            border: 1px solid #0d6efd;
            cursor: pointer;
        }
    </style>
@endpush
@push('scripts')
    <script>
        var FORM_ACTION = "{{ route('account.donate.process', ['method' => '_METHOD_']) }}";
        var SHOW_ACTION = "{{ route('account.donate.show', ['method' => '_METHOD_']) }}";
        var SILK_TYPES = {};
        var SILK_DEFAULT = 0;
        var SPECIAL_METHODS = ['maxicard', 'hipocard', 'custom'];
        @if(config('global.server.version') === 'vSRO')
        SILK_TYPES = {0: @json(__('Normal Silk')), 1: @json(__('Gift Silk')), 2: @json(__('Point Silk'))};
        SILK_DEFAULT = 0;
        @else
        SILK_TYPES = {3: @json(__('Premium Silk')), 1: @json(__('Normal Silk'))};
        SILK_DEFAULT = 3;
        @endif

        document.addEventListener('DOMContentLoaded', function () {
            var donate = document.getElementById('content-donate');
            var details = document.getElementById('content-donate-details');
            var detailsSection = document.getElementById('details-section');

            if (!donate || !details || !detailsSection) {
                return;
            }

            var loadToken = 0;

            function q(sel, ctx) { return (ctx || document).querySelector(sel); }
            function qa(sel, ctx) { return (ctx || document).querySelectorAll(sel); }

            function showDetails(show) {
                detailsSection.classList.toggle('d-none', !show);
            }

            function setBtn(disabled, text) {
                var btn = q('button[type=submit]', details);
                if (!btn) return;
                btn.disabled = disabled;
                if (text) btn.textContent = text;
            }

            function resetDetails() {
                q('input[name=price]', details).value = 0;
                q('.package-name', details).textContent = 'Select a package';
                q('.package-type', details).textContent = 'Type: ' + (SILK_TYPES[SILK_DEFAULT] || '');
                q('.package-price', details).textContent = 'Total amount: 0 USD';
                setBtn(true, 'Buy Now');
            }

            var firstMethod = q('[data-method]');
            if (firstMethod) {
                var firstKey = firstMethod.dataset.method;
                q('form', details).action = FORM_ACTION.replace('_METHOD_', firstKey);
                showDetails(!SPECIAL_METHODS.includes(firstKey));
                resetDetails();
                if (SPECIAL_METHODS.includes(firstKey)) {
                    setBtn(true, 'Not Available');
                }
            }

            function loadPackages(method) {
                var token = ++loadToken;
                resetDetails();
                if (SPECIAL_METHODS.includes(method)) {
                    setBtn(true, 'Not Available');
                }

                donate.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>';

                fetch(SHOW_ACTION.replace('_METHOD_', method), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    })
                    .then(function (r) { if (!r.ok) throw new Error(); return r.text(); })
                    .then(function (html) {
                        if (token !== loadToken) return;
                        donate.innerHTML = html;
                        resetDetails();
                        if (SPECIAL_METHODS.includes(method)) {
                            setBtn(true, 'Not Available');
                        }
                    })
                    .catch(function () {
                        if (token !== loadToken) return;
                        donate.innerHTML = '<div class="alert alert-danger">Failed to load package options.</div>';
                    });
            }

            qa('[data-method]').forEach(function (card) {
                card.addEventListener('click', function () {
                    var method = this.dataset.method;
                    if (location.protocol === 'https:' && method.startsWith('http:')) {
                        method = method.replace(/^http:/, 'https:');
                    }

                    qa('[data-method]').forEach(function (c) { c.classList.remove('selected'); });
                    this.classList.add('selected');

                    showDetails(!SPECIAL_METHODS.includes(method));
                    q('form', details).action = FORM_ACTION.replace('_METHOD_', method);
                    loadPackages(method);
                });
            });

            donate.addEventListener('click', function (e) {
                var card = e.target.closest('.card[data-price]');
                if (!card) return;

                var method = q('[data-method].selected');
                method = method ? method.dataset.method : null;

                qa('#content-donate .card').forEach(function (c) { c.classList.remove('selected'); });
                card.classList.add('selected');

                q('input[name=price]', details).value = card.dataset.price;

                if (SPECIAL_METHODS.includes(method)) {
                    setBtn(true, 'Not Available');
                } else {
                    setBtn(false, 'Buy Now');
                }

                var typeLabel = SILK_TYPES[card.dataset.type] || SILK_TYPES[SILK_DEFAULT] || '';
                q('.package-type', details).textContent = 'Type: ' + typeLabel;
                q('.package-name', details).textContent = 'Package: ' + card.dataset.name;
                q('.package-price', details).textContent = 'Total amount: ' + card.dataset.price + ' ' + card.dataset.currency;
            });
        });
    </script>
@endpush
