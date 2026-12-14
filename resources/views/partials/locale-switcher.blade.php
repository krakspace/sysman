@php
    $currentLocale = app()->getLocale();
    $nextLocale = $currentLocale === 'id' ? 'en' : 'id';
    $nextLabel = $nextLocale === 'id' ? __('Bahasa Indonesia') : __('English');
@endphp

<form method="post" action="{{ route('locale.update') }}" class="d-inline-flex align-items-center" data-app-native>
    @csrf
    <input type="hidden" name="locale" value="{{ $nextLocale }}">
    <button class="nav-link p-2 d-inline-flex align-items-center gap-1" type="submit"
        aria-label="{{ __('Ganti bahasa') }} ({{ $nextLabel }})"
        title="{{ __('Ganti bahasa') }}: {{ $nextLabel }}"
        data-locale-switcher="{{ $currentLocale }}">
        @include('partials.icon', ['name' => 'globe'])
        <span class="fw-semibold text-uppercase">{{ strtoupper($currentLocale) }}</span>
    </button>
</form>
