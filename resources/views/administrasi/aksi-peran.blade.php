<div class="d-flex align-items-center gap-1">
    @if ($role->canBeRenamed())
        <x-button class="btn-sm btn-icon d-none" :aria-label="'Edit peran '.$role->name" title="Edit peran"
            aria-haspopup="dialog" aria-controls="role-offcanvas" data-role-open :data-role-id="$role->uuid"
            :data-role-name="$role->name" :data-role-action="route('admin.roles.update', ['role' => $role] + $roleContext)">
            @include('partials.icon', ['path' => 'M4 20h4l10.5-10.5a2.828 2.828 0 0 0-4-4L4 16v4m9.5-13.5 4 4'])
        </x-button>
    @endif
    <form method="post" action="{{ route('admin.roles.destroy', ['role' => $role] + $roleContext) }}"
        onsubmit="return confirm('Hapus peran ini? Semua pengguna yang memakai peran ini akan kehilangan izinnya.')">
        @csrf
        @method('DELETE')
        <x-button type="submit" class="btn-sm btn-icon text-danger" :aria-label="'Hapus peran '.$role->name" title="Hapus peran">
            @include('partials.icon', ['path' => 'M4 7h16M10 11v6m4 -6v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2 -2l1 -12M9 7V4h6v3'])
        </x-button>
    </form>
</div>
