@pushOnce('styles', 'sop-module-styles')
    <link rel="stylesheet" href="{{ asset('modul-sop-pdf/blade-sop.css') }}?v={{ filemtime(public_path('modul-sop-pdf/blade-sop.css')) }}">
@endPushOnce
