<div class="row mb-3">
    <label for="{{ $name }}" class="col-lg-4 col-form-label text-md-end">
        {{ __('Verification Code') }}
    </label>

    <div class="col-lg-6">
        <input id="{{ $name }}" type="text" class="form-control @error($name) is-invalid @enderror" name="{{ $name }}" value="{{ old($name) }}" required>

        @error($name)
        <span class="invalid-feedback" role="alert">
            <strong>{{ $message }}</strong>
        </span>
        @enderror

        <div class="mt-2">
            <p class="mb-0">
                <button type="submit" form="send-verify-code-{{ $name }}" name="context" value="{{ $name }}" class="btn btn-link p-0">
                    {{ __('Send Verification Code') }}
                </button>
            </p>

            @if(session('verify_code_sent') === $name)
                <span>{{ __('Verification code sent to your current email.') }}</span>
            @endif
        </div>
    </div>
</div>
