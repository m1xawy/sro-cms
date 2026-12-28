@extends('admin.layouts.app')
@section('title', __('Settings'))

@section('content')
    <div>

        {{-- Page Header --}}
        <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
            <h1 class="h2">{{ __('Settings') }}</h1>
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
            <li class="nav-item" role="presentation">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-general" type="button" role="tab">{{ __('General') }}</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-mail" type="button" role="tab">{{ __('Mail') }}</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-captcha" type="button" role="tab">{{ __('Captcha') }}</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-whatsapp" type="button" role="tab">{{ __('WhatsApp') }}</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-cache" type="button" role="tab">{{ __('Cache') }}</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-sliders" type="button" role="tab">{{ __('Sliders') }}</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-footer" type="button" role="tab">{{ __('Footer') }}</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-history" type="button" role="tab">{{ __('History') }}</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-referral" type="button" role="tab">{{ __('Referral') }}</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-tickets" type="button" role="tab">{{ __('Tickets') }}</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-vote" type="button" role="tab">{{ __('Vote') }}</button>
            </li>
        </ul>

        <form method="POST" action="{{ route('admin.settings.update') }}" onsubmit="serializeGeneral()">
            @csrf

            <div class="tab-content">

                {{-- ===================== GENERAL ===================== --}}
                <div class="tab-pane fade show active" id="tab-general" role="tabpanel">

                    <h5 class="fw-semibold mb-3">{{ __('Site Settings') }}</h5>

                    <div class="mb-3">
                        <label class="form-label">{{ __('Site Title') }}</label>
                        <input type="text" class="form-control" name="site_name" value="{{ $settings['site_name'] ?? '' }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Site Description') }}</label>
                        <input type="text" class="form-control" name="site_desc" value="{{ $settings['site_desc'] ?? '' }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Site URL') }}</label>
                        <input type="text" class="form-control" name="site_url" value="{{ $settings['site_url'] ?? '' }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Site Favicon') }}</label>
                        <input type="text" class="form-control" name="site_favicon" value="{{ $settings['site_favicon'] ?? '' }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Site Logo') }}</label>
                        <input type="text" class="form-control" name="site_logo" value="{{ $settings['site_logo'] ?? '' }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Background') }}</label>
                        <input type="text" class="form-control" name="site_background" value="{{ $settings['site_background'] ?? '' }}">
                    </div>

                    <h5 class="fw-semibold mb-3 mt-4">{{ __('Server Settings') }}</h5>

                    <div class="mb-3">
                        <label class="form-label">{{ __('Max Online Players') }}</label>
                        <input type="number" class="form-control" name="max_player" value="{{ $settings['max_player'] ?? '' }}" min="0">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Fake Player Count') }}</label>
                        <input type="number" class="form-control" name="fake_player" value="{{ $settings['fake_player'] ?? '' }}" min="0">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Max Character Level') }}</label>
                        <input type="number" class="form-control" name="max_level" value="{{ $settings['max_level'] ?? '' }}" min="1">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">{{ __('Server Version') }}</label>
                        <input type="text" class="form-control" value="{{ $server['version'] ?? config('global.server.version') }}" disabled>
                        <div class="form-text">{{ __('Read-only. Server version is controlled by SRO_VERSION in the .env file.') }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Guard') }}</label>
                        <select class="form-select" name="server[guard]">
                            @php $guardValue = $server['guard'] ?? config('global.server.guard'); @endphp
                            @foreach(['isro', 'none', 'maxiguard', 'vplus', 'vanguard'] as $guardOption)
                                <option value="{{ $guardOption }}" {{ (string) $guardValue === $guardOption ? 'selected' : '' }}>{{ $guardOption }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __("Login guard used by the in-game web apps (isro = jid+key, none = charname, MaxiGuard/vPlus/Vanguard).") }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Salt Key') }}</label>
                        <input type="text" class="form-control" name="server[saltKey]" value="{{ $server['saltKey'] ?? config('global.server.saltKey') }}">
                    </div>

                    <h5 class="fw-semibold mb-3 mt-4">{{ __('Appearance') }}</h5>

                    <div class="mb-3">
                        <label class="form-label">{{ __('Dark Mode') }}</label>
                        <select class="form-select" name="dark_mode">
                            <option value="switch" {{ ($settings['dark_mode'] ?? '') === 'switch' ? 'selected' : '' }}>Switch</option>
                            <option value="light"  {{ ($settings['dark_mode'] ?? '') === 'light'  ? 'selected' : '' }}>Light</option>
                            <option value="dark"   {{ ($settings['dark_mode'] ?? '') === 'dark'   ? 'selected' : '' }}>Dark</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Default Language') }}</label>
                        <select class="form-select" name="default_locale">
                            <option value="switch" {{ ($settings['default_locale'] ?? '') === 'switch' ? 'selected' : '' }}>Switch</option>
                            @foreach($languages as $code => $item)
                                <option value="{{ $code }}" {{ ($settings['default_locale'] ?? '') === $code ? 'selected' : '' }}>
                                    {{ $item['name'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Theme') }}</label>
                        <select class="form-select" name="theme">
                            <option value="default" {{ ($settings['theme'] ?? '') === 'default' ? 'selected' : '' }}>Default</option>
                            @foreach($themes as $theme)
                                <option value="{{ $theme }}" {{ ($settings['theme'] ?? '') === $theme ? 'selected' : '' }}>
                                    {{ ucfirst($theme) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Timezone') }}</label>
                        <select class="form-select" name="timezone">
                            @foreach($timezones as $tz)
                                <option value="{{ $tz }}" {{ ($settings['timezone'] ?? '') === $tz ? 'selected' : '' }}>{{ $tz }}</option>
                            @endforeach
                        </select>
                    </div>

                    <h5 class="fw-semibold mb-3 mt-4">{{ __('User Settings') }}</h5>

                    <div class="mb-3">
                        <label class="form-label">{{ __('Account Verification') }}</label>
                        <select class="form-select" name="account_verify">
                            <option value="0" {{ ($settings['account_verify'] ?? '') === '0' ? 'selected' : '' }}>Disabled</option>
                            <option value="1" {{ ($settings['account_verify'] ?? '') === '1' ? 'selected' : '' }}>Enabled</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="flood_limit">{{ __('Flood Protection') }}</label>
                        <input type="number" class="form-control" name="flood_limit" id="flood_limit" min="0" max="300" value="{{ $settings['flood_limit'] ?? 0 }}" placeholder="0">
                        <div class="form-text">{{ __('Maximum requests from the same IP in a 5-second window. Example: 10 = at most 10 requests per 5 seconds. 0 = disabled.') }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label d-block">{{ __('Debug Mode') }}</label>
                        <div class="form-check">
                            <input type="hidden" name="app_debug" value="0">
                            <input class="form-check-input" type="checkbox" name="app_debug" value="1"
                                   id="app_debug" {{ !empty($settings['app_debug']) ? 'checked' : '' }}>
                            <label class="form-check-label" for="app_debug">{{ __('Enabled') }}</label>
                        </div>
                        <div class="form-text">{{ __('Shows detailed error messages and enables Laravel Debugbar. Use only while troubleshooting.') }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label d-block">{{ __('Disable Register') }}</label>
                        <div class="form-check">
                            <input type="hidden" name="disable_register" value="0">
                            <input class="form-check-input" type="checkbox" name="disable_register" value="1"
                                   id="disable_register" {{ !empty($settings['disable_register']) ? 'checked' : '' }}>
                            <label class="form-check-label" for="disable_register">{{ __('Enabled') }}</label>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label d-block">{{ __('Register Confirmation') }}</label>
                        <div class="form-check">
                            <input type="hidden" name="register_confirm" value="0">
                            <input class="form-check-input" type="checkbox" name="register_confirm" value="1"
                                   id="register_confirm" {{ !empty($settings['register_confirm']) ? 'checked' : '' }}>
                            <label class="form-check-label" for="register_confirm">{{ __('Enabled') }}</label>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label d-block">{{ __('Duplicate Email (vSRO)') }}</label>
                        <div class="form-check">
                            <input type="hidden" name="duplicate_email" value="0">
                            <input class="form-check-input" type="checkbox" name="duplicate_email" value="1"
                                   id="duplicate_email" {{ !empty($settings['duplicate_email']) ? 'checked' : '' }}>
                            <label class="form-check-label" for="duplicate_email">{{ __('Enabled') }}</label>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label d-block">{{ __('Agree Terms') }}</label>
                        <div class="form-check">
                            <input type="hidden" name="agree_terms" value="0">
                            <input class="form-check-input" type="checkbox" name="agree_terms" value="1"
                                   id="agree_terms" {{ !empty($settings['agree_terms']) ? 'checked' : '' }}>
                            <label class="form-check-label" for="agree_terms">{{ __('Enabled') }}</label>
                        </div>
                    </div>
                </div>

                {{-- ===================== MAIL ===================== --}}
                <div class="tab-pane fade" id="tab-mail" role="tabpanel">

                    <h5 class="fw-semibold mb-3">{{ __('Mail Configuration') }}</h5>

                    <div class="mb-3">
                        <label class="form-label">{{ __('Mailer') }}</label>
                        <select class="form-select" id="mail_mailer">
                            @foreach(['log' => 'Log (debug)', 'smtp' => 'SMTP', 'sendmail' => 'Sendmail', 'mailgun' => 'Mailgun', 'ses' => 'Amazon SES', 'postmark' => 'Postmark'] as $val => $label)
                                <option value="{{ $val }}" {{ ($mail['MAIL_MAILER'] ?? 'log') === $val ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('Use "Log" for local testing — emails are written to storage/logs instead of being sent.') }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Host') }}</label>
                        <input type="text" class="form-control" id="mail_host"
                               value="{{ $mail['MAIL_HOST'] ?? '127.0.0.1' }}" placeholder="smtp.mailtrap.io">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Port') }}</label>
                        <input type="number" class="form-control" id="mail_port"
                               value="{{ $mail['MAIL_PORT'] ?? 2525 }}" placeholder="2525">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Scheme') }}</label>
                        <select class="form-select" id="mail_scheme">
                            @foreach(['null' => 'None', 'tls' => 'TLS', 'ssl' => 'SSL'] as $val => $label)
                                <option value="{{ $val }}" {{ ($mail['MAIL_SCHEME'] ?? 'null') === $val ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Username') }}</label>
                        <input type="text" class="form-control" id="mail_username"
                               value="{{ ($mail['MAIL_USERNAME'] ?? 'null') !== 'null' ? ($mail['MAIL_USERNAME'] ?? '') : '' }}"
                               placeholder="null">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Password') }}</label>
                        <input type="text" class="form-control" id="mail_password"
                               value="{{ ($mail['MAIL_PASSWORD'] ?? 'null') !== 'null' ? ($mail['MAIL_PASSWORD'] ?? '') : '' }}"
                               placeholder="null">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('From Address') }}</label>
                        <input type="email" class="form-control" id="mail_from_address"
                               value="{{ $mail['MAIL_FROM_ADDRESS'] ?? 'hello@example.com' }}" placeholder="hello@example.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('From Name') }}</label>
                        <input type="text" class="form-control" id="mail_from_name"
                               value="{{ $mail['MAIL_FROM_NAME'] ?? $appName }}" placeholder="{{ $appName }}">
                    </div>

                    <input type="hidden" id="mail" name="mail">
                </div>

                {{-- ===================== CAPTCHA ===================== --}}
                <div class="tab-pane fade" id="tab-captcha" role="tabpanel">

                    <h5 class="fw-semibold mb-3">{{ __('reCAPTCHA Configuration') }}</h5>

                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="captcha_enabled"
                                {{ !empty($captcha['enabled']) ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold" for="captcha_enabled">{{ __('Enable Captcha') }}</label>
                        </div>
                        <div class="form-text">{{ __('Protects login, register, and contact forms from bots.') }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Site Key') }}</label>
                        <input type="text" class="form-control" id="captcha_sitekey"
                               value="{{ $captcha['sitekey'] ?? '' }}" placeholder="RECAPTCHA_SITEKEY">
                        <div class="form-text">
                            {{ __('The public key used in the frontend widget.') }}
                            <a href="https://www.google.com/recaptcha/admin" target="_blank">{{ __('Get keys from Google') }} &nearr;</a>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Secret Key') }}</label>
                        <input type="text" class="form-control" id="captcha_secret"
                               value="{{ $captcha['secret'] ?? '' }}" placeholder="RECAPTCHA_SECRET">
                        <div class="form-text">{{ __('The private key used for server-side verification. Keep this secret.') }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Timeout (seconds)') }}</label>
                        <input type="number" class="form-control" id="captcha_timeout"
                               min="1" max="120" value="{{ $captcha['options']['timeout'] ?? 30 }}">
                    </div>

                    <input type="hidden" id="captcha" name="captcha">
                </div>

                {{-- ===================== WHATSAPP ===================== --}}
                <div class="tab-pane fade" id="tab-whatsapp" role="tabpanel">

                    <h5 class="fw-semibold mb-3">{{ __('Twilio WhatsApp API Configuration') }}</h5>
                    <p class="text-muted small mb-3">
                        {{ __('Used to send WhatsApp messages for registration, verification codes and account updates. Get your credentials from the') }}
                        <a href="https://console.twilio.com" target="_blank">{{ __('Twilio Console') }} &nearr;</a>.
                    </p>

                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="whatsapp_enabled"
                                {{ !empty($whatsapp['enabled']) ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold" for="whatsapp_enabled">{{ __('Enable WhatsApp') }}</label>
                        </div>
                        <div class="form-text">{{ __('Used for registration sends, verification codes (update account info, update password, reset secondary password, etc.).') }}</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">{{ __('Account SID') }}</label>
                        <input type="text" class="form-control" id="whatsapp_account_sid"
                               value="{{ $whatsapp['account_sid'] ?? '' }}" placeholder="ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Auth Token') }}</label>
                        <input type="password" class="form-control" id="whatsapp_auth_token"
                               value="{{ $whatsapp['auth_token'] ?? '' }}" placeholder="Your Twilio auth token">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('From (WhatsApp sender number)') }}</label>
                        <input type="text" class="form-control" id="whatsapp_from"
                               value="{{ $whatsapp['from'] ?? '14155238886' }}" placeholder="14155238886">
                        <div class="form-text">{{ __('Numbers only, no +. The Twilio sandbox number is 14155238886.') }}</div>
                    </div>

                    <div class="border-top pt-3 mt-3">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="whatsapp_welcome_enabled" {{ !empty($whatsapp['welcome_enabled'] ?? true) ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold" for="whatsapp_welcome_enabled">{{ __('Send WhatsApp welcome message') }}</label>
                            <div class="form-text">{{ __('When on, the message below is sent after registration to users who provided a phone number.') }}</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">{{ __('Welcome message') }}</label>
                            <textarea class="form-control" id="whatsapp_welcome_message" rows="2"
                                      placeholder="Welcome to :site, :username! Your account has been created successfully.">{{ $whatsapp['welcome_message'] ?? 'Welcome to :site, :username! Your account has been created successfully.' }}</textarea>
                            <div class="form-text">{{ __('Placeholders: :site (site name), :username (new account username).') }}</div>
                        </div>

                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="whatsapp_confirm_enabled" {{ !empty($whatsapp['confirm_enabled']) ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold" for="whatsapp_confirm_enabled">{{ __('Send register confirmation via WhatsApp') }}</label>
                            <div class="form-text">{{ __('Replaces the email account verification with a WhatsApp verification link on registration. Requires "Register Confirmation" in the General tab.') }}</div>
                        </div>

                        <div class="mb-3 mt-2">
                            <label class="form-label">{{ __('Confirmation message') }}</label>
                            <textarea class="form-control" id="whatsapp_confirm_message" rows="2"
                                      placeholder="Confirm your account here: :verify_link">{{ $whatsapp['confirm_message'] ?? 'Confirm your account here: :verify_link' }}</textarea>
                            <div class="form-text">{{ __('Sent after registration when the register confirmation toggle is on. Placeholders: :verify_link (verification link), :site (site name), :username (new account username).') }}</div>
                        </div>
                    </div>

                    <input type="hidden" id="whatsapp" name="whatsapp">
                </div>

                {{-- ===================== CACHE ===================== --}}
                <div class="tab-pane fade" id="tab-cache" role="tabpanel">

                    <h5 class="fw-semibold mb-3">{{ __('Cache Settings') }}</h5>
                    <p class="text-muted small mb-3">{{ __('All values are in seconds.') }}</p>

                    @foreach($cache as $cacheKey => $cacheValue)
                        <div class="mb-3">
                            <label class="form-label">{{ ucwords(str_replace('_', ' ', $cacheKey)) }}</label>
                            <input type="number" class="form-control" name="cache[{{ $cacheKey }}]"
                                   value="{{ $cacheValue }}" min="0">
                        </div>
                    @endforeach
                </div>

                {{-- ===================== SLIDERS ===================== --}}
                <div class="tab-pane fade" id="tab-sliders" role="tabpanel">

                    <p class="text-muted small mb-3">{{ __('Manage homepage carousel slides.') }}</p>

                    <button type="button" class="btn btn-secondary btn-sm mb-3" onclick="addSlide()">{{ __('+ Add Slide') }}</button>

                    <div id="slidersContainer">
                        @foreach($sliders as $index => $slide)
                            <div class="card mb-3 slider-item">
                                <div class="card-header slider-title">
                                    <span class="fw-semibold">{{ __('Slide') }} #{{ $index + 1 }}</span>
                                </div>
                                <div class="card-body slider-body">
                                    <div class="mb-3">
                                        <label class="form-label">{{ __('Title') }}</label>
                                        <input type="text" class="form-control" data-sl="title" value="{{ $slide['title'] ?? '' }}">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{{ __('Description') }}</label>
                                        <textarea class="form-control" data-sl="desc" rows="2">{{ $slide['desc'] ?? '' }}</textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{{ __('Image URL') }}</label>
                                        <input type="text" class="form-control" data-sl="image" value="{{ $slide['image'] ?? '' }}" placeholder="https://...">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{{ __('Button Label') }}</label>
                                        <input type="text" class="form-control" data-sl="btn_label" value="{{ $slide['btn_label'] ?? '' }}" placeholder="Sign Up">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">{{ __('Button URL') }}</label>
                                        <input type="text" class="form-control" data-sl="btn_url" value="{{ $slide['btn_url'] ?? '#' }}" placeholder="#">
                                    </div>
                                    <button type="button" class="btn btn-sm btn-danger"
                                            onclick="this.closest('.slider-item').remove(); reindexSliders()">
                                        {{ __('Remove') }}
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <input type="hidden" id="sliders" name="sliders">
                </div>

                {{-- ===================== FOOTER ===================== --}}
                <div class="tab-pane fade" id="tab-footer" role="tabpanel">

                    <h5 class="fw-semibold mb-3">{{ __('General Links') }}</h5>
                    <p class="text-muted small mb-3">{{ __('Navigation links shown in the footer.') }}</p>

                    <button type="button" class="btn btn-secondary btn-sm mb-3" onclick="addFooterGeneralRow()">{{ __('+ Add Row') }}</button>

                    <table class="table table-bordered align-middle mb-4" id="footer-general">
                        <thead >
                        <tr>
                            <th>{{ __('Name') }}</th>
                            <th>{{ __('URL') }}</th>
                            <th style="width: 80px;">{{ __('Action') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($footer['general'] ?? [] as $item)
                            <tr>
                                <td><input type="text" class="form-control form-control-sm" data-fi="name" value="{{ $item['name'] ?? '' }}"></td>
                                <td><input type="text" class="form-control form-control-sm" data-fi="url"  value="{{ $item['url']  ?? '' }}"></td>
                                <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>
                            </tr>
                        @empty
                            <tr>
                                <td><input type="text" class="form-control form-control-sm" data-fi="name" placeholder="{{ __('Home') }}"></td>
                                <td><input type="text" class="form-control form-control-sm" data-fi="url"  placeholder="#"></td>
                                <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>

                    <h5 class="fw-semibold mb-3">{{ __('Social Links') }}</h5>
                    <p class="text-muted small mb-3">{{ __('Social media links. Use Font Awesome icon HTML in the Icon column.') }}</p>

                    <button type="button" class="btn btn-secondary btn-sm mb-3" onclick="addFooterSocialRow()">{{ __('+ Add Row') }}</button>

                    <table class="table table-bordered align-middle mb-4" id="footer-social">
                        <thead >
                        <tr>
                            <th>{{ __('Name') }}</th>
                            <th>{{ __('URL') }}</th>
                            <th>{{ __('Icon (FA HTML)') }}</th>
                            <th style="width: 80px;">{{ __('Action') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($footer['social'] ?? [] as $item)
                            <tr>
                                <td><input type="text" class="form-control form-control-sm" data-fi="name"  value="{{ $item['name']  ?? '' }}"></td>
                                <td><input type="text" class="form-control form-control-sm" data-fi="url"   value="{{ $item['url']   ?? '' }}"></td>
                                <td><input type="text" class="form-control form-control-sm font-monospace"  data-fi="image" value="{{ $item['image'] ?? '' }}" placeholder='<i class="fab fa-facebook-f"></i>'></td>
                                <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>
                            </tr>
                        @empty
                            <tr>
                                <td><input type="text" class="form-control form-control-sm" data-fi="name"  placeholder="Facebook"></td>
                                <td><input type="text" class="form-control form-control-sm" data-fi="url"   placeholder="https://facebook.com/..."></td>
                                <td><input type="text" class="form-control form-control-sm font-monospace"  data-fi="image" placeholder='<i class="fab fa-facebook-f"></i>'></td>
                                <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>

                    <h5 class="fw-semibold mb-3">{{ __('Backlinks') }}</h5>
                    <p class="text-muted small mb-3">{{ __('External sites that link back to your server.') }}</p>

                    <button type="button" class="btn btn-secondary btn-sm mb-3" onclick="addFooterBacklinkRow()">{{ __('+ Add Row') }}</button>

                    <table class="table table-bordered align-middle" id="footer-backlink">
                        <thead >
                        <tr>
                            <th>{{ __('Name') }}</th>
                            <th>{{ __('URL') }}</th>
                            <th>{{ __('Image URL') }}</th>
                            <th style="width: 80px;">{{ __('Action') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($footer['backlink'] ?? [] as $item)
                            <tr>
                                <td><input type="text" class="form-control form-control-sm" data-fi="name"  value="{{ $item['name']  ?? '' }}"></td>
                                <td><input type="text" class="form-control form-control-sm" data-fi="url"   value="{{ $item['url']   ?? '' }}"></td>
                                <td><input type="text" class="form-control form-control-sm" data-fi="image" value="{{ $item['image'] ?? '' }}" placeholder="https://example.com/logo.png"></td>
                                <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>
                            </tr>
                        @empty
                            <tr>
                                <td><input type="text" class="form-control form-control-sm" data-fi="name"  placeholder="Elitepvpers"></td>
                                <td><input type="text" class="form-control form-control-sm" data-fi="url"   placeholder="https://..."></td>
                                <td><input type="text" class="form-control form-control-sm" data-fi="image" placeholder="https://example.com/logo.png"></td>
                                <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>

                    <input type="hidden" id="footer" name="footer">
                </div>

                {{-- ===================== HISTORY ===================== --}}
                <div class="tab-pane fade" id="tab-history" role="tabpanel">

                    <h5 class="fw-semibold mb-3">{{ __('History Features') }}</h5>
                    <p class="text-muted small mb-3">{{ __('Enable or disable history tracking features.') }}</p>

                    <div class="d-flex flex-column gap-2">
                        @foreach([
                            'schedule'        => __('Event Schedule'),
                            'unique'          => __('Unique Tracker'),
                            'unique_advanced' => __('Advanced Unique Tracker'),
                            'fortress'        => __('Fortress History'),
                            'global'          => __('Global History'),
                            'pvp_kill'        => __('PvP Kills'),
                            'job_kill'        => __('Job Kills'),
                            'item_plus'       => __('Item Plus'),
                            'item_drop'       => __('Item Drop'),
                        ] as $key => $label)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox"
                                       id="history_{{ $key }}" data-hist="{{ $key }}"
                                    {{ !empty($history[$key]) ? 'checked' : '' }}>
                                <label class="form-check-label" for="history_{{ $key }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>

                    <input type="hidden" id="history" name="history">
                </div>

                {{-- ===================== REFERRAL ===================== --}}
                <div class="tab-pane fade" id="tab-referral" role="tabpanel">

                    <h5 class="fw-semibold mb-3">{{ __('Referral System') }}</h5>

                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="referral_enabled"
                                {{ !empty($referral['enabled']) ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold" for="referral_enabled">{{ __('Enable Referral System') }}</label>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Reward Points') }}</label>
                        <input type="number" class="form-control" id="referral_reward_points"
                               min="0" value="{{ $referral['reward_points'] ?? 5 }}">
                        <div class="form-text">{{ __('Points awarded per referral. Set to 0 to disable rewards.') }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Minimum Redeem') }}</label>
                        <input type="number" class="form-control" id="referral_minimum_redeem"
                               min="0" value="{{ $referral['minimum_redeem'] ?? 25 }}">
                        <div class="form-text">{{ __('Minimum points required before a user can redeem.') }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Reward Silk Type') }}</label>
                        <select class="form-select" id="referral_reward_type">
                            @if(config('global.server.version') === 'vSRO')
                                <option value="0" {{ ($referral['reward_type'] ?? 0) == 0 ? 'selected' : '' }}>{{ __('Normal') }}</option>
                                <option value="1" {{ ($referral['reward_type'] ?? 0) == 1 ? 'selected' : '' }}>{{ __('Gift') }}</option>
                                <option value="2" {{ ($referral['reward_type'] ?? 0) == 2 ? 'selected' : '' }}>{{ __('Point') }}</option>
                            @else
                                <option value="3" {{ ($referral['reward_type'] ?? 3) == 3 ? 'selected' : '' }}>{{ __('Premium') }}</option>
                                <option value="1" {{ ($referral['reward_type'] ?? 3) == 1 ? 'selected' : '' }}>{{ __('Normal') }}</option>
                            @endif
                        </select>
                        <div class="form-text">{{ __('Silk type awarded when a user redeems their referral points.') }}</div>
                    </div>

                    <input type="hidden" id="referral" name="referral">
                </div>

                {{-- ===================== TICKETS ===================== --}}
                <div class="tab-pane fade" id="tab-tickets" role="tabpanel">

                    <h5 class="fw-semibold mb-3">{{ __('Ticket System') }}</h5>

                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="tickets_enabled"
                                {{ !empty($tickets['enabled']) ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold" for="tickets_enabled">{{ __('Enable Ticket System') }}</label>
                        </div>
                    </div>

                    <h6 class="mb-1">{{ __('Categories') }}</h6>
                    <p class="text-muted small mb-3">{{ __('Define the ticket categories users can choose from.') }}</p>

                    <button type="button" class="btn btn-secondary btn-sm mb-3" onclick="addTicketCategory()">{{ __('+ Add Category') }}</button>

                    <table class="table table-bordered align-middle" id="ticketCategoriesTable">
                        <thead >
                        <tr>
                            <th>{{ __('Label') }}</th>
                            <th style="width: 80px;">{{ __('Action') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($tickets['categories'] ?? [] as $catKey => $catLabel)
                            <tr>
                                <td><input type="text" class="form-control form-control-sm" data-tc="label" value="{{ $catLabel }}"></td>
                                <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>
                            </tr>
                        @empty
                            <tr>
                                <td><input type="text" class="form-control form-control-sm" data-tc="label" placeholder="Sales"></td>
                                <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>

                    <input type="hidden" id="tickets" name="tickets">
                </div>

                {{-- ===================== VOTE ===================== --}}
                <div class="tab-pane fade" id="tab-vote" role="tabpanel">

                    @foreach($vote as $voteKey => $voteItem)
                        <div class="card mb-3">
                            <div class="card-header fw-semibold">{{ $voteItem['name'] ?? ucfirst($voteKey) }}</div>
                            <div class="card-body">

                                <div class="alert alert-info py-2 mb-3">
                                    @if($voteKey === 'top100arena')
                                        {{ __('Callback URL:') }} <code>{{ $appUrl }}/postback/top100arena?key=YOUR_SECRET&amp;id=</code>
                                    @elseif($voteKey === 'arenatop100')
                                        {{ __('Postback URL:') }} <code>{{ $appUrl }}/postback/arenatop100?key=YOUR_SECRET</code>
                                    @elseif($voteKey === 'silkroadservers')
                                        {{ __('Postback URL:') }} <code>{{ $appUrl }}/postback/silkroadservers?key=YOUR_SECRET</code>
                                    @elseif($voteKey === 'privateserver')
                                        {{ __('Callback URL:') }} <code>{{ $appUrl }}/postback/privateserver</code>
                                    @elseif($voteKey === 'silkroadtopservers')
                                        {{ __('Postback URL:') }} <code>{{ $appUrl }}/postback/silkroadtopservers?postback={USER_ID}</code>
                                    @else
                                        {{ __('Postback URL:') }} <code>{{ $appUrl }}/postback/{{ $voteKey }}</code>
                                    @endif
                                </div>

                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox"
                                               id="vote_{{ $voteKey }}_enabled"
                                            {{ !empty($voteItem['enabled']) ? 'checked' : '' }}>
                                        <label class="form-check-label" for="vote_{{ $voteKey }}_enabled">{{ __('Enabled') }}</label>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Vote Name') }}</label>
                                    <input type="text" class="form-control" id="vote_{{ $voteKey }}_name" value="{{ $voteItem['name'] ?? '' }}">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Vote URL') }}</label>
                                    <input type="text" class="form-control font-monospace" id="vote_{{ $voteKey }}_url"
                                           value="{{ $voteItem['url'] ?? '' }}" placeholder="https://...{JID}">
                                    <div class="form-text">{{ __("Use {JID} as placeholder for the player's username.") }}</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Vote Image') }}</label>
                                    <input type="text" class="form-control font-monospace" id="vote_{{ $voteKey }}_image" value="{{ $voteItem['image'] ?? '' }}">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Reward Points') }}</label>
                                    <input type="number" class="form-control" id="vote_{{ $voteKey }}_reward"
                                           min="0" value="{{ $voteItem['reward'] ?? 5 }}">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">{{ __('Reward Silk Type') }}</label>
                                    <select class="form-select" id="vote_{{ $voteKey }}_type">
                                        @if(config('global.server.version') === 'vSRO')
                                            <option value="0" {{ ($voteItem['type'] ?? 0) == 0 ? 'selected' : '' }}>{{ __('Normal') }}</option>
                                            <option value="1" {{ ($voteItem['type'] ?? 0) == 1 ? 'selected' : '' }}>{{ __('Gift') }}</option>
                                            <option value="2" {{ ($voteItem['type'] ?? 0) == 2 ? 'selected' : '' }}>{{ __('Point') }}</option>
                                        @else
                                            <option value="3" {{ ($voteItem['type'] ?? 3) == 3 ? 'selected' : '' }}>{{ __('Premium') }}</option>
                                            <option value="1" {{ ($voteItem['type'] ?? 3) == 1 ? 'selected' : '' }}>{{ __('Normal') }}</option>
                                        @endif
                                    </select>
                                    <div class="form-text">{{ __('Silk type awarded when a player votes on this site.') }}</div>
                                </div>
                                @if($voteKey !== 'privateserver')
                                    <div class="mb-3">
                                        <label class="form-label">{{ __('Timeout (hours)') }}</label>
                                        <input type="number" class="form-control" id="vote_{{ $voteKey }}_timeout"
                                               min="1" value="{{ $voteItem['timeout'] ?? 12 }}">
                                    </div>
                                @endif
                                @if($voteKey === 'gtop100')
                                    <div class="mb-3">
                                        <label class="form-label">{{ __('Pingback Key') }}</label>
                                        <input type="text" class="form-control font-monospace" id="vote_{{ $voteKey }}_pingbackkey"
                                               value="{{ $voteItem['pingbackkey'] ?? '' }}" placeholder="Your GTop100 pingback key">
                                        <div class="form-text">{{ __('Required to verify GTop100 pingbacks.') }}</div>
                                    </div>
                                @else
                                    @if($voteKey === 'top100arena')
                                        <div class="mb-3">
                                            <label class="form-label">{{ __('Secret Key') }}</label>
                                            <input type="text" class="form-control font-monospace" id="vote_{{ $voteKey }}_secret"
                                                   value="{{ $voteItem['secret'] ?? '' }}" placeholder="Long random secret">
                                            <div class="form-text">{{ __('Must match the key= value in the callback URL saved on Top100 Arena.') }}</div>
                                        </div>
                                    @elseif($voteKey === 'arenatop100')
                                        <div class="mb-3">
                                            <label class="form-label">{{ __('Secret Key') }}</label>
                                            <input type="text" class="form-control font-monospace" id="vote_{{ $voteKey }}_secret"
                                                   value="{{ $voteItem['secret'] ?? '' }}" placeholder="Long random secret">
                                            <div class="form-text">{{ __('Must match the key= value in the postback URL saved in ArenaTop100 account settings.') }}</div>
                                        </div>
                                    @elseif($voteKey === 'elitetop100x')
                                        <div class="mb-3">
                                            <label class="form-label">{{ __('Secret Key') }}</label>
                                            <input type="text" class="form-control font-monospace" id="vote_{{ $voteKey }}_secret"
                                                   value="{{ $voteItem['secret'] ?? '' }}" placeholder="Postback secret">
                                            <div class="form-text">{{ __('Must match the Postback Secret saved in your EliteTop100x account.') }}</div>
                                        </div>
                                    @elseif($voteKey === 'silkroadservers')
                                        <div class="mb-3">
                                            <label class="form-label">{{ __('Secret Key') }}</label>
                                            <input type="text" class="form-control font-monospace" id="vote_{{ $voteKey }}_secret"
                                                   value="{{ $voteItem['secret'] ?? '' }}" placeholder="Long random secret">
                                            <div class="form-text">{{ __('Must match the key= value in the Callback Vote Check URL saved in your Silkroad Servers account.') }}</div>
                                        </div>
                                    @elseif($voteKey === 'privateserver')
                                        <div class="mb-3">
                                            <label class="form-label">{{ __('Secret Key') }}</label>
                                            <input type="text" class="form-control font-monospace" id="vote_{{ $voteKey }}_secret"
                                                   value="{{ $voteItem['secret'] ?? '' }}" placeholder="Callback token">
                                            <div class="form-text">{{ __('Must match the token generated under Callback in your Private Servers account. It is sent in the POST body, not the URL.') }}</div>
                                        </div>
                                    @endif
                                    @if(! in_array($voteKey, ['arenatop100', 'elitetop100x', 'privateserver', 'silkroadtopservers'], true))
                                        <div class="mb-3">
                                            <label class="form-label">{{ __('Allowed IP(s)') }}</label>
                                            <input type="text" class="form-control font-monospace" id="vote_{{ $voteKey }}_ip" value="{{ $voteItem['ip'] ?? '' }}">
                                        </div>
                                    @endif
                                @endif
                                @if($voteKey === 'vote4rewards')
                                    <div class="mb-3">
                                        <label class="form-label">{{ __('Webhook Secret') }}</label>
                                        <input type="text" class="form-control" id="vote_{{ $voteKey }}_webhook_secret"
                                               value="{{ $voteItem['webhook_secret'] ?? '' }}" placeholder="Webhook secret from Vote4Rewards">
                                        <div class="form-text">{{ __('From Vote4Rewards dashboard → Package → Secret. Used to verify the X-Webhook-Signature HMAC.') }}</div>
                                    </div>
                                @endif

                            </div>
                        </div>
                    @endforeach

                    <input type="hidden" id="vote" name="vote">
                </div>

            </div>{{-- .tab-content --}}

            <div class="mt-4">
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </form>
    </div>

    <script>
        // ─── Referral ─────────────────────────────────────────────────────────────────
        function serializeReferral() {
            document.getElementById('referral').value = JSON.stringify({
                enabled:        document.getElementById('referral_enabled').checked,
                reward_points:  parseInt(document.getElementById('referral_reward_points').value)  || 0,
                reward_type:    parseInt(document.getElementById('referral_reward_type').value)    || 0,
                minimum_redeem: parseInt(document.getElementById('referral_minimum_redeem').value) || 0,
            });
        }

        // ─── Ranking (History extra toggles) ─────────────────────────────────────────
        // ─── Tickets ──────────────────────────────────────────────────────────────────
        function addTicketCategory() {
            const tbody = document.querySelector('#ticketCategoriesTable tbody');
            const row   = tbody.insertRow();
            row.innerHTML = `
            <td><input type="text" class="form-control form-control-sm" data-tc="label" placeholder="Category Label"></td>
            <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>`;
        }

        function serializeTickets() {
            const categories = {};
            document.querySelectorAll('#ticketCategoriesTable tbody tr').forEach(tr => {
                const label = tr.querySelector('[data-tc="label"]').value.trim();
                if (label) {
                    const key = label.toLowerCase().replace(/[^a-z0-9]+/g, '_');
                    categories[key] = label;
                }
            });
            document.getElementById('tickets').value = JSON.stringify({
                enabled:    document.getElementById('tickets_enabled').checked,
                categories: categories,
            });
        }

        // ─── Sliders ──────────────────────────────────────────────────────────────────
        function reindexSliders() {
            document.querySelectorAll('#slidersContainer .slider-item').forEach((card, i) => {
                card.querySelector('.slider-title span').textContent = `{{ __('Slide') }} #${i + 1}`;
            });
        }

        function addSlide() {
            const container = document.getElementById('slidersContainer');
            const index     = container.querySelectorAll('.slider-item').length + 1;
            const card      = document.createElement('div');
            card.className  = 'card mb-3 slider-item';
            card.innerHTML  = `
            <div class="card-header slider-title">
                <span class="fw-semibold">{{ __('Slide') }} #${index}</span>
            </div>
            <div class="card-body slider-body">
                <div class="mb-3">
                    <label class="form-label">{{ __('Title') }}</label>
                    <input type="text" class="form-control" data-sl="title">
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Description') }}</label>
                    <textarea class="form-control" data-sl="desc" rows="2"></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Image URL') }}</label>
                    <input type="text" class="form-control" data-sl="image" placeholder="https://...">
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Button Label') }}</label>
                    <input type="text" class="form-control" data-sl="btn_label" placeholder="Sign Up">
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Button URL') }}</label>
                    <input type="text" class="form-control" data-sl="btn_url" placeholder="#">
                </div>
                <button type="button" class="btn btn-sm btn-danger" onclick="this.closest('.slider-item').remove(); reindexSliders()">
                    {{ __('Remove') }}
            </button>
        </div>`;
            container.appendChild(card);
        }

        function serializeSliders() {
            const slides = Array.from(document.querySelectorAll('#slidersContainer .slider-item')).map(card => ({
                title: card.querySelector('[data-sl="title"]').value,
                desc:  card.querySelector('[data-sl="desc"]').value,
                image:       card.querySelector('[data-sl="image"]').value,
                btn_label:   card.querySelector('[data-sl="btn_label"]').value,
                btn_url:     card.querySelector('[data-sl="btn_url"]').value,
            }));
            document.getElementById('sliders').value = JSON.stringify(slides);
        }

        // ─── Footer ───────────────────────────────────────────────────────────────────
        function addFooterGeneralRow() {
            const tbody = document.querySelector('#footer-general tbody');
            const row   = tbody.insertRow();
            row.innerHTML = `
            <td><input type="text" class="form-control form-control-sm" data-fi="name" placeholder="{{ __('Home') }}"></td>
            <td><input type="text" class="form-control form-control-sm" data-fi="url"  placeholder="#"></td>
            <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>`;
        }

        function addFooterSocialRow() {
            const tbody = document.querySelector('#footer-social tbody');
            const row   = tbody.insertRow();
            row.innerHTML = `
            <td><input type="text" class="form-control form-control-sm" data-fi="name"  placeholder="Facebook"></td>
            <td><input type="text" class="form-control form-control-sm" data-fi="url"   placeholder="https://facebook.com/..."></td>
            <td><input type="text" class="form-control form-control-sm font-monospace"  data-fi="image" placeholder='&lt;i class="fab fa-facebook-f"&gt;&lt;/i&gt;'></td>
            <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>`;
        }

        function addFooterBacklinkRow() {
            const tbody = document.querySelector('#footer-backlink tbody');
            const row   = tbody.insertRow();
            row.innerHTML = `
            <td><input type="text" class="form-control form-control-sm" data-fi="name"  placeholder="Elitepvpers"></td>
            <td><input type="text" class="form-control form-control-sm" data-fi="url"   placeholder="https://..."></td>
            <td><input type="text" class="form-control form-control-sm" data-fi="image" placeholder="https://example.com/logo.png"></td>
            <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">{{ __('Remove') }}</button></td>`;
        }

        function serializeFooter() {
            let existing = {};
            const existingInput = document.getElementById('footer');
            if (existingInput && existingInput.value) {
                try { existing = JSON.parse(existingInput.value); } catch {}
            }

            ['general', 'social', 'backlink'].forEach(section => {
                const table = document.getElementById('footer-' + section);
                if (! table) return;
                existing[section] = Array.from(table.querySelectorAll('tbody tr')).map(tr => ({
                    name:  tr.querySelector('[data-fi="name"]').value,
                    url:   tr.querySelector('[data-fi="url"]').value,
                    image: tr.querySelector('[data-fi="image"]')?.value ?? '',
                })).filter(r => r.name || r.url);
            });

            document.getElementById('footer').value = JSON.stringify(existing);
        }

        // ─── Vote ─────────────────────────────────────────────────────────────────────
        const voteKeys = @json(array_keys($vote));

        function serializeVote() {
            const result = {};
            voteKeys.forEach(key => {
                const enabled = document.getElementById('vote_' + key + '_enabled');
                if (! enabled) return;
                result[key] = {
                    enabled: enabled.checked,
                    route:   key,
                    name:    document.getElementById('vote_' + key + '_name')?.value    ?? '',
                    url:     document.getElementById('vote_' + key + '_url')?.value     ?? '',
                    image:   document.getElementById('vote_' + key + '_image')?.value   ?? '',
                    reward:  parseInt(document.getElementById('vote_' + key + '_reward')?.value)  || 5,
                    type:    parseInt(document.getElementById('vote_' + key + '_type')?.value)    || 0,
                    timeout: parseInt(document.getElementById('vote_' + key + '_timeout')?.value) || 12,
                };
                const ip = document.getElementById('vote_' + key + '_ip');
                if (ip) result[key].ip = ip.value;
                const pingbackkey = document.getElementById('vote_' + key + '_pingbackkey');
                if (pingbackkey) result[key].pingbackkey = pingbackkey.value;
                const secret = document.getElementById('vote_' + key + '_secret');
                if (secret) result[key].secret = secret.value;
                const ws = document.getElementById('vote_' + key + '_webhook_secret');
                if (ws) result[key].webhook_secret = ws.value;
            });
            document.getElementById('vote').value = JSON.stringify(result);
        }

        // ─── Mail ─────────────────────────────────────────────────────────────────────
        function serializeMail() {
            document.getElementById('mail').value = JSON.stringify({
                MAIL_MAILER:       document.getElementById('mail_mailer').value,
                MAIL_HOST:         document.getElementById('mail_host').value,
                MAIL_PORT:         document.getElementById('mail_port').value,
                MAIL_SCHEME:       document.getElementById('mail_scheme').value,
                MAIL_USERNAME:     document.getElementById('mail_username').value || 'null',
                MAIL_PASSWORD:     document.getElementById('mail_password').value || 'null',
                MAIL_FROM_ADDRESS: document.getElementById('mail_from_address').value,
                MAIL_FROM_NAME:    document.getElementById('mail_from_name').value,
            });
        }

        // ─── Captcha ──────────────────────────────────────────────────────────────────
        function serializeCaptcha() {
            document.getElementById('captcha').value = JSON.stringify({
                enabled: document.getElementById('captcha_enabled').checked,
                sitekey: document.getElementById('captcha_sitekey').value,
                secret:  document.getElementById('captcha_secret').value,
                options: {
                    timeout: parseInt(document.getElementById('captcha_timeout').value) || 30,
                },
            });
        }

        // ─── WhatsApp ────────────────────────────────────────────────────────────────
        function serializeWhatsapp() {
            document.getElementById('whatsapp').value = JSON.stringify({
                enabled: document.getElementById('whatsapp_enabled').checked,
                account_sid: document.getElementById('whatsapp_account_sid').value,
                auth_token: document.getElementById('whatsapp_auth_token').value,
                from: document.getElementById('whatsapp_from').value,
                welcome_enabled: document.getElementById('whatsapp_welcome_enabled').checked,
                welcome_message: document.getElementById('whatsapp_welcome_message').value,
                confirm_enabled: document.getElementById('whatsapp_confirm_enabled').checked,
                confirm_message: document.getElementById('whatsapp_confirm_message').value,
            });
        }

        // ─── History ──────────────────────────────────────────────────────────────────
        function serializeHistory() {
            const history = {};
            document.querySelectorAll('[data-hist]').forEach(input => {
                history[input.dataset.hist] = input.checked;
            });
            document.getElementById('history').value = JSON.stringify(history);
        }

        // ─── Main ─────────────────────────────────────────────────────────────────────
        function serializeGeneral() {
            serializeReferral();
            serializeTickets();
            serializeSliders();
            serializeFooter();
            serializeVote();
            serializeMail();
            serializeCaptcha();
            serializeWhatsapp();
            serializeHistory();
        }
    </script>
@endsection
