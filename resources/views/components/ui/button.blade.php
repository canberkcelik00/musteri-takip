@props(['variant' => 'secondary', 'size' => 'md', 'href' => null, 'type' => 'button', 'icon' => false, 'busy' => null])

{{--
    A pill button. `primary` is the screen's one filled button, `danger` is tinted red (never a filled red),
    everything else is `secondary`. With `href` it is a link.

    While its request runs, Livewire marks a button `data-loading` (the spinner is CSS, for every button). `busy`
    is the text shown meanwhile, for the slow ones.
--}}
@php
    $classes = [
        'ui-btn',
        'ui-btn-primary' => $variant === 'primary',
        'ui-btn-danger' => $variant === 'danger',
        'ui-btn-sm' => $size === 'sm',
        'ui-btn-icon' => $icon,
    ];
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@elseif ($busy !== null)
    <button type="{{ $type }}" {{ $attributes->class($classes) }} @if ($attributes->has('wire:click')) wire:loading.attr="disabled" wire:target="{{ $attributes->get('wire:click') }}" @endif><span class="ui-btn-idle">{{ $slot }}</span><span class="ui-btn-busy">{{ $busy }}</span></button>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
