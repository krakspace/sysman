@unless ($summaryOnly ?? false)
    @pushOnce('styles')
        <link rel="stylesheet" href="{{ asset('modul-sop-pdf/assets/quill/quill.snow.css') }}">
        @if ($selectApprovers ?? false)
            <link rel="stylesheet" href="{{ asset('modul-sop-pdf/assets/select2/select2.min.css') }}">
        @endif
        <link rel="stylesheet" href="{{ asset('modul-sop-pdf/blade-sop.css') }}">
    @endPushOnce
@endunless

@pushOnce('scripts')
    <template id="sop-button-default"><x-button class="btn-sm" /></template>
    <template id="sop-button-primary"><x-button variant="primary" class="btn-sm" /></template>
    <script>window.sopStatusCodes = {{ Js::from(\App\Services\SopStatus::browserCodes()) }};</script>
    <script>window.sopReviewStatus = {{ Js::from(array_column(\App\SopReviewStatus::cases(), 'value', 'name')) }};</script>
    @unless ($summaryOnly ?? false)
        @if ($selectApprovers ?? false)
            <script defer src="{{ asset('modul-sop-pdf/assets/select2/jquery.min.js') }}"></script>
            <script defer src="{{ asset('modul-sop-pdf/assets/select2/select2.min.js') }}"></script>
            <script defer src="{{ asset('modul-sop-pdf/assets/select2/id.js') }}"></script>
        @endif
        <script defer src="{{ asset('modul-sop-pdf/unit-access.js') }}"></script>
        <script defer src="{{ asset('modul-sop-pdf/assets/quill/quill.js') }}"></script>
        <script defer src="{{ asset('modul-sop-pdf/assets/logo-data.js') }}"></script>
        <script defer src="{{ asset('modul-sop-pdf/template.js') }}"></script>
        <script defer src="{{ asset('modul-sop-pdf/procedure.js') }}"></script>
        <script defer src="{{ asset('modul-sop-pdf/layout.js') }}"></script>
        <script defer src="{{ asset('modul-sop-pdf/export.js') }}"></script>
    @endunless
    <script defer src="{{ asset('modul-sop-pdf/blade-sop.js') }}"></script>
@endPushOnce
