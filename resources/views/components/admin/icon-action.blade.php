@props(['icon', 'label', 'href' => null, 'variant' => null, 'type' => 'button', 'disabled' => false])
@php($classes = 'admin-row-action'.($variant ? ' is-'.$variant : ''))
@if($href)
    <a class="{{ $classes }}" href="{{ $href }}" aria-label="{{ $label }}" title="{{ $label }}">
        @include('admin.overview._icon', ['name' => $icon])
        <span class="sr-only">{{ $label }}</span>
    </a>
@else
    <button class="{{ $classes }}" type="{{ $type }}" aria-label="{{ $label }}" title="{{ $label }}" @disabled($disabled)>
        @include('admin.overview._icon', ['name' => $icon])
        <span class="sr-only">{{ $label }}</span>
    </button>
@endif
