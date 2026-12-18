@props(['title', 'headingId'])

<section {{ $attributes->class('card')->merge(['aria-labelledby' => $headingId]) }}>
    <header class="card-header d-flex flex-wrap align-items-center gap-2">
        <h2 class="card-title" id="{{ $headingId }}">{{ $title }}</h2>
        @isset($actions)
            <div class="card-actions btn-list">{{ $actions }}</div>
        @endisset
    </header>
    {{ $slot }}
</section>
