@pushOnce('styles')
    <link rel="stylesheet" href="{{ asset('modul-sop-pdf/assets/select2/select2.min.css') }}">
@endPushOnce

@pushOnce('scripts')
    <script defer data-app-shared src="{{ asset('modul-sop-pdf/assets/select2/jquery.min.js') }}"></script>
    <script defer data-app-shared src="{{ asset('modul-sop-pdf/assets/select2/select2.min.js') }}"></script>
    <script defer data-app-shared src="{{ asset('modul-sop-pdf/assets/select2/id.js') }}"></script>
    <script defer src="{{ asset('modul-sop-pdf/related-units.js') }}?v={{ filemtime(public_path('modul-sop-pdf/related-units.js')) }}" data-default-value="{{ config('sop.related_units_default') }}"></script>
@endPushOnce
