@extends('admin.layouts.app')
@section('title', __('Donate Settings'))

@section('content')
    <div>

        <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
            <h1 class="h2">{{ __('Donate Settings') }}</h1>
            <form action="{{ route('admin.settings.clear-cache') }}" method="POST"
                  onsubmit="return confirm('{{ __('Are you sure you want to clear all caches?') }}')">
                @csrf
                <button type="submit" class="btn btn-danger">{{ __('Clear All Cache') }}</button>
            </form>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        <ul class="nav nav-tabs mb-3" role="tablist">
            @foreach($gateways as $key => $gateway)
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ $loop->first ? 'active' : '' }}"
                            data-bs-toggle="tab"
                            data-bs-target="#gw-{{ $key }}"
                            type="button" role="tab">
                        {{ $gateway['name'] ?? ucfirst($key) }}
                    </button>
                </li>
            @endforeach
        </ul>

        <form method="POST" action="{{ route('admin.settings.update') }}" id="donateForm">
            @csrf

            <div class="tab-content">
                @foreach($gateways as $key => $gateway)
                    <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}"
                         id="gw-{{ $key }}" role="tabpanel">

                        @if(in_array($key, ['paymob', 'hipopay', 'binance']))
                            <div class="alert alert-info mb-3">
                                {{ __('Webhook URL:') }} <code>{{ config('app.url') }}/webhook/{{ $key }}</code>
                            </div>
                        @endif

                        @if($key === 'custom')
                            <h5 class="fw-semibold mb-3">{{ __('Custom Donate Method') }}</h5>

                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox"
                                           id="{{ $key }}_enabled"
                                        {{ !empty($gateway['enabled']) ? 'checked' : '' }}>
                                    <label class="form-check-label fw-semibold" for="{{ $key }}_enabled">{{ __('Enabled') }}</label>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">{{ __('Method Title') }}</label>
                                <input type="text" class="form-control" id="{{ $key }}_name"
                                       value="{{ $gateway['name'] ?? '' }}"
                                       placeholder="{{ $gateway['name'] ?? '' }}">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">{{ __('Image Path') }}</label>
                                <input type="text" class="form-control" id="{{ $key }}_image"
                                       value="{{ $gateway['image'] ?? '' }}"
                                       placeholder="{{ $gateway['image'] ?? '' }}">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">{{ __('HTML Body') }}</label>
                                <textarea class="form-control" id="{{ $key }}_html" rows="12"
                                          placeholder="<div>...</div>">{{ $gateway['html'] ?? '' }}</textarea>
                                <div class="form-text">{{ __('This HTML will be shown to users on the donate page.') }}</div>
                            </div>

                            <input type="hidden" id="payload-{{ $key }}" name="{{ $key }}">
                        @else
                            <h5 class="fw-semibold mb-3">{{ __('General') }}</h5>

                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox"
                                           id="{{ $key }}_enabled"
                                        {{ !empty($gateway['enabled']) ? 'checked' : '' }}>
                                    <label class="form-check-label fw-semibold" for="{{ $key }}_enabled">{{ __('Enabled') }}</label>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">{{ __('Display Name') }}</label>
                                <input type="text" class="form-control" id="{{ $key }}_name"
                                       value="{{ $gateway['name'] ?? ucfirst($key) }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">{{ __('Currency') }}</label>
                                <input type="text" class="form-control" id="{{ $key }}_currency"
                                       value="{{ $gateway['currency'] ?? 'USD' }}" placeholder="USD">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">{{ __('Image Path') }}</label>
                                <input type="text" class="form-control" id="{{ $key }}_image"
                                       value="{{ $gateway['image'] ?? '' }}">
                            </div>

                            <h5 class="fw-semibold mb-3 mt-4">{{ __('Credentials') }}</h5>

                            @if($key === 'paypal')
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Mode') }}</label>
                                    <select class="form-select" id="{{ $key }}_mode">
                                        <option value="sandbox" {{ ($gateway['mode'] ?? 'sandbox') === 'sandbox' ? 'selected' : '' }}>Sandbox</option>
                                        <option value="live"    {{ ($gateway['mode'] ?? 'sandbox') === 'live'    ? 'selected' : '' }}>Live</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Endpoint') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_endpoint"
                                           value="{{ $gateway['endpoint'] ?? '' }}"
                                           placeholder="https://api-m.sandbox.paypal.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Client ID') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_client_id"
                                           value="{{ $gateway['client_id'] ?? '' }}" placeholder="PAYPAL_CLIENT_ID">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Client Secret') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_client_secret"
                                           value="{{ $gateway['client_secret'] ?? '' }}" placeholder="PAYPAL_CLIENT_SECRET">
                                </div>

                            @elseif($key === 'stripe')
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Endpoint') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_endpoint"
                                           value="{{ $gateway['endpoint'] ?? '' }}" placeholder="https://api.stripe.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Secret Key') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_secret_key"
                                           value="{{ $gateway['secret_key'] ?? '' }}" placeholder="STRIPE_SECRET_KEY">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Publishable Key') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_publishable_key"
                                           value="{{ $gateway['publishable_key'] ?? '' }}" placeholder="STRIPE_PUBLISHABLE_KEY">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Webhook Secret') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_webhook_secret"
                                           value="{{ $gateway['webhook_secret'] ?? '' }}" placeholder="STRIPE_WEBHOOK_SECRET">
                                </div>



                            @elseif($key === 'binance')
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Endpoint') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_endpoint"
                                           value="{{ $gateway['endpoint'] ?? '' }}" placeholder="https://bpay.binanceapi.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('API Key') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_api_key"
                                           value="{{ $gateway['api_key'] ?? '' }}" placeholder="BINANCE_PAY_API_KEY">
                                    <div class="form-text">{{ __('API Identity Key (Certificate SN) from Binance Merchant Admin.') }}</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('API Secret') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_api_secret"
                                           value="{{ $gateway['api_secret'] ?? '' }}" placeholder="BINANCE_PAY_API_SECRET">
                                </div>

                            @elseif($key === 'paymob')
                                <div class="mb-3">
                                    <label class="form-label">{{ __('API Endpoint') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_endpoint"
                                           value="{{ $gateway['endpoint'] ?? '' }}" placeholder="https://accept.paymob.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Checkout Endpoint') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_checkout_endpoint"
                                           value="{{ $gateway['checkout_endpoint'] ?? '' }}" placeholder="https://eg.checkout.paymob.com">
                                    <div class="form-text">{{ __('Regional Unified Checkout URL: Egypt, UAE, KSA, or Oman.') }}</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Secret Key') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_secret_key"
                                           value="{{ $gateway['secret_key'] ?? '' }}" placeholder="PAYMOB_SECRET_KEY">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Public Key') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_public_key"
                                           value="{{ $gateway['public_key'] ?? '' }}" placeholder="PAYMOB_PUBLIC_KEY">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('HMAC Secret') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_hmac_secret"
                                           value="{{ $gateway['hmac_secret'] ?? '' }}" placeholder="PAYMOB_HMAC_SECRET">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Integration ID') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_integration_id"
                                           value="{{ $gateway['integration_id'] ?? '' }}" placeholder="PAYMOB_INTEGRATION_ID">
                                    <div class="form-text">{{ __('Use one integration ID or a comma-separated list.') }}</div>
                                </div>

                            @elseif($key === 'maxicard')
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Endpoint') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_endpoint"
                                           value="{{ $gateway['endpoint'] ?? '' }}" placeholder="https://www.maxigame.org/epin/yukle.php">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('API Key') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_api_key"
                                           value="{{ $gateway['api_key'] ?? '' }}" placeholder="MAXICARD_API_KEY">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('API Password') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_api_password"
                                           value="{{ $gateway['api_password'] ?? '' }}" placeholder="MAXICARD_API_PASSWORD">
                                </div>

                            @elseif($key === 'hipocard')
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Mode') }}</label>
                                    <select class="form-select" id="{{ $key }}_mode">
                                        <option value="sandbox"    {{ ($gateway['mode'] ?? 'sandbox') === 'sandbox'    ? 'selected' : '' }}>Sandbox</option>
                                        <option value="production" {{ ($gateway['mode'] ?? 'sandbox') === 'production' ? 'selected' : '' }}>Production</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Endpoint') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_endpoint"
                                           value="{{ $gateway['endpoint'] ?? '' }}"
                                           placeholder="https://www.hipopotamya.com/api/sandbox/v1/hipocard/epins">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('API Key') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_api_key"
                                           value="{{ $gateway['api_key'] ?? '' }}" placeholder="HIPOCARD_API_KEY">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('API Password') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_api_password"
                                           value="{{ $gateway['api_password'] ?? '' }}" placeholder="HIPOCARD_API_PASSWORD">
                                </div>

                            @elseif($key === 'hipopay')
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Commission Type') }}</label>
                                    <select class="form-select" id="{{ $key }}_commission_type">
                                        <option value="1" {{ ($gateway['commission_type'] ?? 1) == 1 ? 'selected' : '' }}>{{ __('Type 1') }}</option>
                                        <option value="2" {{ ($gateway['commission_type'] ?? 1) == 2 ? 'selected' : '' }}>{{ __('Type 2') }}</option>
                                        <option value="3" {{ ($gateway['commission_type'] ?? 1) == 3 ? 'selected' : '' }}>{{ __('Type 3') }}</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Endpoint') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_endpoint"
                                           value="{{ $gateway['endpoint'] ?? '' }}"
                                           placeholder="https://www.hipopotamya.com/api/v1/merchants/payment/token">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('API Key') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_api_key"
                                           value="{{ $gateway['api_key'] ?? '' }}" placeholder="HIPOPAY_API_KEY">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('API Password') }}</label>
                                    <input type="text" class="form-control" id="{{ $key }}_api_password"
                                           value="{{ $gateway['api_password'] ?? '' }}" placeholder="HIPOPAY_API_PASSWORD">
                                </div>

                            @else
                                <div class="alert alert-info">
                                    {{ __('No specific credential fields available for this gateway.') }}
                                </div>
                            @endif

                            <h5 class="fw-semibold mb-3 mt-4">{{ __('Packages') }}</h5>

                            <button type="button" class="btn btn-secondary btn-sm mb-3"
                                    onclick="addPackageRow('pkg-table-{{ $key }}')">
                                {{ __('+ Add Package') }}
                            </button>

                            <table class="table table-bordered align-middle" id="pkg-table-{{ $key }}">
                                <thead >
                                <tr>
                                    <th>{{ __('Name') }}</th>
                                    <th style="width: 130px;">{{ __('Price') }}</th>
                                    <th style="width: 130px;">{{ __('Silk Value') }}</th>
                                    <th style="width: 120px;">{{ __('Silk Type') }}</th>
                                    <th style="width: 80px;">{{ __('Action') }}</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($gateway['package'] ?? [] as $pkg)
                                    <tr>
                                        <td><input type="text"   class="form-control form-control-sm" data-pkg="name"  value="{{ $pkg['name']  ?? '' }}"></td>
                                        <td><input type="number" class="form-control form-control-sm" data-pkg="price" value="{{ $pkg['price'] ?? '' }}" step="0.01" min="0"></td>
                                        <td><input type="number" class="form-control form-control-sm" data-pkg="value" value="{{ $pkg['value'] ?? '' }}" min="0"></td>
                                        <td>
                                            <select class="form-select form-select-sm" data-pkg="type">
                                                @if(config('global.server.version') === 'vSRO')
                                                    <option value="0" {{ ($pkg['type'] ?? 0) == 0 ? 'selected' : '' }}>{{ __('Normal') }}</option>
                                                    <option value="1" {{ ($pkg['type'] ?? 0) == 1 ? 'selected' : '' }}>{{ __('Gift') }}</option>
                                                    <option value="2" {{ ($pkg['type'] ?? 0) == 2 ? 'selected' : '' }}>{{ __('Point') }}</option>
                                                @else
                                                    <option value="3" {{ ($pkg['type'] ?? 3) == 3 ? 'selected' : '' }}>{{ __('Premium') }}</option>
                                                    <option value="1" {{ ($pkg['type'] ?? 3) == 1 ? 'selected' : '' }}>{{ __('Normal') }}</option>
                                                @endif
                                            </select>
                                        </td>
                                        <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>

                            <input type="hidden" id="payload-{{ $key }}" name="{{ $key }}">
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="mt-4">
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </form>
    </div>
@endsection

@push('styles')
    <link href="https://cdn.jsdelivr.net/npm/summernote@0.9.0/dist/summernote-bs5.min.css" rel="stylesheet">
@endpush

@push('scripts')
    <script src="https://code.jquery.com/jquery-1.12.4.min.js" integrity="sha256-ZosEbRLbNQzLpnKIkEdrPv7lOy9C27hHQ+Xp8a4MxAQ=" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/summernote@0.9.0/dist/summernote-bs5.min.js"></script>
    <script>
        const donateCustomDefaults = @json($donateCustomDefaults ?? []);

        function addPackageRow(tableId) {
            const tbody = document.getElementById(tableId).querySelector('tbody');
            const row   = tbody.insertRow();
            row.innerHTML = `
            <td><input type="text"   class="form-control form-control-sm" data-pkg="name"  placeholder="500 Silk"></td>
            <td><input type="number" class="form-control form-control-sm" data-pkg="price" placeholder="5.00" step="0.01" min="0"></td>
            <td><input type="number" class="form-control form-control-sm" data-pkg="value" placeholder="500" min="0"></td>
            <td>
                <select class="form-select form-select-sm" data-pkg="type">
                    @if(config('global.server.version') === 'vSRO')
                    <option value="0">{{ __('Normal') }}</option>
                    <option value="1">{{ __('Gift') }}</option>
                    <option value="2">{{ __('Point') }}</option>
                    @else
                    <option value="3" selected>{{ __('Premium') }}</option>
                    <option value="1">{{ __('Normal') }}</option>
                    @endif
                </select>
            </td>
            <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>`;
        }

        function serializeGateway(key) {
            const commonFields = ['enabled', 'name', 'currency', 'image'];

            if (key === 'custom') {
                const title = document.getElementById(key + '_name').value;
                const image = document.getElementById(key + '_image').value;
                const enabled = document.getElementById(key + '_enabled').checked;
                const $editor = $('#' + key + '_html');
                let htmlBody = '';

                // Use Summernote only if it fully initialized (summernoteReady flag).
                // Falling back to the raw textarea avoids sending empty HTML when
                // Summernote hasn't finished booting (the intermittent wipe bug).
                if (summernoteReady && $editor.length) {
                    htmlBody = $editor.summernote('code');
                } else {
                    htmlBody = document.getElementById(key + '_html').value;
                }

                const payload = {
                    enabled,
                    name: title || (donateCustomDefaults.name || ''),
                    route: key,
                    currency: donateCustomDefaults.currency || 'USD',
                    image: (image || '').trim() || (donateCustomDefaults.image || ''),
                    html: htmlBody,
                    package: [],
                };
                document.getElementById('payload-' + key).value = JSON.stringify(payload);
                return;
            }

            const payload = {
                enabled:  document.getElementById(key + '_enabled').checked,
                name:     document.getElementById(key + '_name').value,
                currency: document.getElementById(key + '_currency').value,
                image:    document.getElementById(key + '_image').value,
                route:    key,
            };

            document.querySelectorAll(`#gw-${key} [id^="${key}_"]`).forEach(el => {
                const fieldKey = el.id.slice(key.length + 1);
                if (commonFields.includes(fieldKey) || fieldKey.startsWith('payload')) return;

                if (el.tagName === 'TEXTAREA' && (fieldKey === 'authorized_ips' || fieldKey === 'authorized_ranges')) {
                    const trimmed = el.value.trim();
                    payload[fieldKey] = trimmed ? trimmed.split('\n').map(v => v.trim()).filter(Boolean) : [];
                } else {
                    payload[fieldKey] = el.type === 'checkbox' ? el.checked : el.value;
                }
            });

            payload.package = Array.from(document.querySelectorAll(`#pkg-table-${key} tbody tr`))
                .map(tr => ({
                    name:  tr.querySelector('[data-pkg="name"]').value,
                    price: parseFloat(tr.querySelector('[data-pkg="price"]').value) || 0,
                    value: parseInt(tr.querySelector('[data-pkg="value"]').value)   || 0,
                    type:  parseInt(tr.querySelector('[data-pkg="type"]').value)    || 0,
                }))
                .filter(p => p.name || p.price || p.value);

            document.getElementById('payload-' + key).value = JSON.stringify(payload);
        }

        const endpointMap = {
            paypal:   { sandbox: 'https://api-m.sandbox.paypal.com',                         live:       'https://api-m.paypal.com' },
            hipocard: { sandbox: 'https://www.hipopotamya.com/api/sandbox/v1/hipocard/epins', production: 'https://www.hipopotamya.com/api/v1/hipocard/epins' },
        };

        let summernoteReady = false;

        document.addEventListener('DOMContentLoaded', function () {
            Object.entries(endpointMap).forEach(([key, modes]) => {
                const modeEl     = document.getElementById(key + '_mode');
                const endpointEl = document.getElementById(key + '_endpoint');
                if (modeEl && endpointEl) {
                    modeEl.addEventListener('change', function () {
                        endpointEl.value = modes[this.value] ?? endpointEl.value;
                    });
                }
            });

            if ($('#custom_html').length && typeof $.fn.summernote === 'function') {
                $('#custom_html').summernote({
                    placeholder: 'Add your custom donate HTML content...',
                    tabsize: 2,
                    height: 320,
                    codeviewIframeFilter: true,
                    callbacks: {
                        onInit: function () { summernoteReady = true; }
                    }
                });
            }
        });

        document.getElementById('donateForm').addEventListener('submit', function () {
            const gateways = @json(array_keys($gateways));
            gateways.forEach(serializeGateway);
        });
    </script>
@endpush
