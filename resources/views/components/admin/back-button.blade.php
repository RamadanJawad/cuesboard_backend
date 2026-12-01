@props(['href', 'label' => 'Back'])
<a class="admin-back-button" href="{{ $href }}" aria-label="{{ $label }}">
    <svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true" focusable="false"><path d="M12.5 4.5 7 10l5.5 5.5M7.5 10H17" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
    <span>{{ $label }}</span>
</a>
