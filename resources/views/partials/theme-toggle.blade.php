<button class="btn btn-ghost-secondary app-theme-toggle" id="app-theme-toggle" type="button" data-theme-toggle
    aria-label="{{ __('Mode gelap') }}" title="{{ __('Mode gelap') }}" aria-pressed="false"
    data-dark-label="{{ __('Mode gelap') }}" data-light-label="{{ __('Mode terang') }}">
    <span data-theme-icon="dark">
        @include('partials.icon', ['name' => 'moon', 'iconId' => 'theme-moon'])
    </span>
    <span data-theme-icon="light">
        @include('partials.icon', ['name' => 'sun', 'iconId' => 'theme-sun'])
    </span>
</button>
