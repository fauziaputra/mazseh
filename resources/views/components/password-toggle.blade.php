@props(['for', 'label' => 'kata sandi'])

<button type="button" class="password-toggle" data-reveal="{{ $for }}" aria-label="Tampilkan {{ Str::lower($label) }}" aria-pressed="false" title="Tampilkan kata sandi">
    <x-icon name="eye" />
    <x-icon name="eye-off" />
</button>
