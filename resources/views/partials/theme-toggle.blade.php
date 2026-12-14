<button class="btn btn-ghost-secondary btn-icon app-theme-toggle flex-shrink-0" id="app-theme-toggle" type="button" data-theme-toggle
    aria-label="{{ __('Mode gelap') }}" title="{{ __('Mode gelap') }}" aria-pressed="false">
    <span data-theme-icon="dark">
        @include('partials.icon', ['name' => 'moon', 'iconId' => 'theme-moon'])
    </span>
    <span data-theme-icon="light" class="d-none" hidden>
        @include('partials.icon', ['name' => 'sun', 'iconId' => 'theme-sun'])
    </span>
</button>
