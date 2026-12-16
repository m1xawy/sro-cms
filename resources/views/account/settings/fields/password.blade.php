<div class="row mb-3">
    <label for="{{ $name }}" class="col-lg-4 col-form-label text-md-end">{{ $label }}</label>

    <div class="col-lg-6">
        <input id="{{ $name }}" type="password" class="form-control @error($name, $bag ?? 'default') is-invalid @enderror" name="{{ $name }}" required @if(!empty($autocomplete)) autocomplete="{{ $autocomplete }}" @endif>

        @error($name, $bag ?? 'default')
        <span class="invalid-feedback" role="alert">
            <strong>{{ $message }}</strong>
        </span>
        @enderror
    </div>
</div>
