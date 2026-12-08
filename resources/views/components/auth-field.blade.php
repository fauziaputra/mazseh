@props(['name', 'label', 'type' => 'text', 'hint' => null])

@php
    $isPassword = $type === 'password';
    $describedBy = trim(($hint ? "{$name}-hint " : '') . ($errors->has($name) ? "{$name}-error" : ''));
@endphp

<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <div class="auth-input">
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" @unless($isPassword) value="{{ old($name) }}" @endunless required @if($describedBy) aria-describedby="{{ $describedBy }}" @endif @error($name) aria-invalid="true" @enderror {{ $attributes }}>
        @if($isPassword)
            <button type="button" class="auth-reveal" data-reveal="{{ $name }}" aria-label="Tampilkan {{ Str::lower($label) }}" aria-pressed="false">Lihat</button>
        @endif
    </div>
    @if($hint)
        <span class="hint" id="{{ $name }}-hint">{{ $hint }}</span>
    @endif
    @error($name)
        <span class="field-error" id="{{ $name }}-error">{{ $message }}</span>
    @enderror
</div>
