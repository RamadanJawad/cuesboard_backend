@props(['country', 'class' => ''])

@if($country)
    <span {{ $attributes->class(['admin-country-label', $class]) }}>
        @if($country->flag_emoji)
            <span class="admin-country-flag" role="img" aria-label="{{ $country->name }} flag">{{ $country->flag_emoji }}</span>
        @endif
        <span class="admin-country-label-name">{{ $country->name }}</span>
    </span>
@endif
