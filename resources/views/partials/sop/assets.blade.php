@unless ($summaryOnly ?? false)
    @include('partials.sop.confirmation')
    @pushOnce('styles')
        <link rel="stylesheet" href="{{ asset('modul-sop-pdf/assets/quill/quill.snow.css') }}">
        <link rel="stylesheet" href="{{ asset('modul-sop-pdf/assets/select2/select2.min.css') }}">
    @endPushOnce
    @include('partials.sop.styles')
@endunless

@pushOnce('scripts')
    <template id="sop-button-default"><x-button class="btn-sm" /></template>
    <template id="sop-button-primary"><x-button variant="primary" class="btn-sm" /></template>
    <template id="sop-button-danger"><x-button variant="danger" class="btn-sm" /></template>
    @foreach (['file-type-pdf', 'shield-check', 'file-pencil', 'history', 'pencil', 'trash', 'device-floppy'] as $icon)
        <template id="sop-action-{{ $icon }}"><x-action-icon :name="$icon" /></template>
    @endforeach
    <script>window.sopStatusCodes = {{ Js::from(\App\Services\Sop\SopStatus::browserCodes()) }};</script>
    <script>window.sopReviewStatus = {{ Js::from(array_column(\App\Services\Sop\SopReviewStatus::cases(), 'value', 'name')) }};</script>
    @unless ($summaryOnly ?? false)
        <script defer data-app-shared src="{{ asset('modul-sop-pdf/assets/select2/jquery.min.js') }}"></script>
        <script defer data-app-shared src="{{ asset('modul-sop-pdf/assets/select2/select2.min.js') }}"></script>
        <script defer data-app-shared src="{{ asset('modul-sop-pdf/assets/select2/id.js') }}"></script>
        <script defer src="{{ asset('modul-sop-pdf/related-units.js') }}?v={{ filemtime(public_path('modul-sop-pdf/related-units.js')) }}" data-default-value="{{ config('sop.related_units_default') }}"></script>
        <script defer data-app-shared src="{{ asset('modul-sop-pdf/unit-access.js') }}?v={{ filemtime(public_path('modul-sop-pdf/unit-access.js')) }}"></script>
        <script defer data-app-shared src="{{ asset('modul-sop-pdf/assets/quill/quill.js') }}"></script>
        <script defer data-app-shared src="{{ asset('modul-sop-pdf/assets/logo-data.js') }}"></script>
        <script defer data-app-shared src="{{ asset('modul-sop-pdf/template.js') }}"></script>
        <script defer data-app-shared src="{{ asset('modul-sop-pdf/procedure.js') }}"></script>
        <script defer data-app-shared src="{{ asset('modul-sop-pdf/layout.js') }}"></script>
        <script defer data-app-shared src="{{ asset('modul-sop-pdf/export.js') }}"></script>
    @endunless
    <script defer data-app-shared src="{{ asset('modul-sop-pdf/icons.js') }}?v={{ filemtime(public_path('modul-sop-pdf/icons.js')) }}"></script>
    <script defer src="{{ asset('modul-sop-pdf/blade-sop.js') }}?v={{ filemtime(public_path('modul-sop-pdf/blade-sop.js')) }}"></script>
@endPushOnce
