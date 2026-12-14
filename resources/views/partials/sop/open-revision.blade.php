<form method="post" action="{{ route('sop.versions.revise', $versionId) }}">
    @csrf
    <input type="hidden" name="open_editor" value="1">
    <x-action-button variant="primary" class="btn-sm" type="submit" icon="file-pencil"
        :label="$label ?? 'Revisi SOP'" :icon-only="$iconOnly ?? false" />
</form>
