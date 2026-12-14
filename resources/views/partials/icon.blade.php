@php
    $tablerIcons = [
        'trash' => [
            'M4 7l16 0',
            'M10 11l0 6',
            'M14 11l0 6',
            'M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2 -2l1 -12',
            'M9 7v-3a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v3',
        ],
        'pencil' => [
            'M4 20h4l10.5 -10.5a2.828 2.828 0 1 0 -4 -4l-10.5 10.5v4',
            'M13.5 6.5l4 4',
        ],
        'plus' => [
            'M12 5l0 14',
            'M5 12l14 0',
        ],
        'x' => [
            'M18 6l-12 12',
            'M6 6l12 12',
        ],
        'globe' => [
            'M3 12a9 9 0 1 0 18 0a9 9 0 0 0 -18 0',
            'M3.6 9h16.8',
            'M3.6 15h16.8',
            'M11.5 3a17 17 0 0 0 0 18',
            'M12.5 3a17 17 0 0 1 0 18',
        ],
        'sun' => [
            'M12 12m-4 0a4 4 0 1 0 8 0a4 4 0 1 0 -8 0',
            'M3 12h1m8 -9v1m8 8h1m-9 8v1m-6.4 -15.4l.7 .7m12.1 -.7l-.7 .7m0 11.4l.7 .7m-12.1 -.7l-.7 .7',
        ],
        'moon' => [
            'M12 3c.132 0 .263 0 .393 0a7.5 7.5 0 0 0 7.92 12.446a9 9 0 1 1 -8.313 -12.454z',
        ],
    ];

    $segments = isset($name) && isset($tablerIcons[$name])
        ? $tablerIcons[$name]
        : ($paths ?? (isset($path) ? [$path] : []));
@endphp

<svg class="icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
    @isset($iconId) id="{{ $iconId }}" @endisset
    @if ($iconHidden ?? false) hidden @endif>
    @foreach ($segments as $segment)
        <path d="{{ $segment }}"/>
    @endforeach
</svg>
