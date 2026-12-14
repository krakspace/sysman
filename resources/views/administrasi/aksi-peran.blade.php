<div class="d-flex align-items-center gap-1">
    @if ($role->canBeRenamed())
        <x-button class="btn-sm btn-icon d-none" :aria-label="'Edit peran '.$role->name" title="Edit peran"
            aria-haspopup="dialog" aria-controls="role-offcanvas" data-role-open :data-role-id="$role->uuid"
            :data-role-name="$role->name" :data-role-action="route('admin.roles.update', ['role' => $role] + $roleContext)">
            <x-action-icon name="pencil" />
        </x-button>
    @endif
    <form method="post" action="{{ route('admin.roles.destroy', ['role' => $role] + $roleContext) }}"
        onsubmit="return confirm('Hapus peran ini? Semua pengguna yang memakai peran ini akan kehilangan izinnya.')">
        @csrf
        @method('DELETE')
        <x-button type="submit" class="btn-sm btn-icon text-danger" :aria-label="'Hapus peran '.$role->name" title="Hapus peran">
            <x-action-icon name="trash" />
        </x-button>
    </form>
</div>
