<div class="card">
    <div class="card-header">{{ __('Reset Secondary Password') }}</div>

    <div class="card-body">
        @if(session('passcode_success'))
            <div class="alert alert-success">{{ session('passcode_success') }}</div>
        @endif

        @if(session('passcode_error'))
            <div class="alert alert-danger">{{ session('passcode_error') }}</div>
        @endif

        @if(config('global.account_verify', 0))
            <form id="send-verify-code-verify_code_secondary" method="POST" action="{{ route('account.resend.verify.code') }}" class="d-none">
                @csrf
            </form>
        @endif

        <form method="POST" action="{{ route('account.reset.secondary.password') }}">
            @csrf

            @if(!config('global.account_verify', 0))
                @include('account.settings.fields.password', ['name' => 'password', 'label' => __('Password'),])
            @else
                @include('account.settings.fields.verify-code', ['name' => 'verify_code_secondary'])
            @endif

            <div class="row mb-0">
                <div class="col-lg-6 offset-md-4">
                    <button type="submit" class="btn btn-primary">
                        {{ __('Reset') }}
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
