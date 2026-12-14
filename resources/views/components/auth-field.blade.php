@props(['name', 'label', 'type' => 'text', 'hint' => null, 'value' => null])

@php
    $isPassword = $type === 'password';
    $describedBy = trim(($hint ? "{$name}-hint " : '') . ($errors->has($name) ? "{$name}-error" : ''));
@endphp

<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <div class="auth-input password-field">
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" @unless($isPassword) value="{{ old($name, $value) }}" @endunless required @if($describedBy) aria-describedby="{{ $describedBy }}" @endif @error($name) aria-invalid="true" @enderror {{ $attributes }}>
        @if($isPassword)
            <x-password-toggle :for="$name" :label="$label" />
        @endif
    </div>
    @if($hint)
        <span class="hint" id="{{ $name }}-hint">{{ $hint }}</span>
    @endif
    @error($name)
        <span class="field-error" id="{{ $name }}-error">{{ $message }}</span>
    @enderror
</div>
