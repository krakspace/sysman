<button class="nav-link p-2 d-inline-flex align-items-center justify-content-center" type="button" data-theme-toggle
    aria-label="{{ __('Mode gelap') }}" title="{{ __('Mode gelap') }}" aria-pressed="false">
    <span data-theme-icon="dark">
        @include('partials.icon', ['name' => 'moon'])
    </span>
    <span data-theme-icon="light" class="d-none" hidden>
        @include('partials.icon', ['name' => 'sun'])
    </span>
</button>
