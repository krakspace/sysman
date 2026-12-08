<form method="post" action="{{ route('sop.versions.revise', $versionId) }}">
    @csrf
    <input type="hidden" name="open_editor" value="1">
    <x-button variant="primary" class="btn-sm" type="submit">{{ $label ?? 'Revisi SOP' }}</x-button>
</form>
