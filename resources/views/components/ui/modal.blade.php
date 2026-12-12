@props(['open', 'escape' => true, 'backdropClass' => 'modal-backdrop', 'onBackdrop' => null])

<div x-show="{{ $open }}" x-cloak role="dialog" aria-modal="true" {{ $attributes->merge(['class' => 'fixed inset-0']) }} @if ($escape) @keydown.escape.window="{{ $open }} = false" @endif>
    <div class="{{ $backdropClass }}" @click="{{ $onBackdrop ?? $open . ' = false' }}" aria-hidden="true"></div>
    {{ $slot }}
</div>
