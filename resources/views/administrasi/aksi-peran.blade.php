<div class="d-flex align-items-center gap-1">
    @if ($role->canBeRenamed())
        <x-button class="btn-sm btn-icon d-none" :aria-label="__('Edit peran').' '.$role->name" :title="__('Edit peran')"
            aria-haspopup="dialog" aria-controls="role-edit-modal" data-bs-toggle="modal" data-bs-target="#role-edit-modal"
            data-role-edit :data-role-id="$role->uuid"
            :data-role-name="$role->name" :data-role-action="route('admin.roles.update', ['role' => $role] + $roleContext)">
            <x-action-icon name="pencil" />
        </x-button>
    @endif
    <form method="post" action="{{ route('admin.roles.destroy', ['role' => $role] + $roleContext) }}"
        data-confirm-title="{{ __('Hapus') }}"
        data-confirm-detail="{{ __('Hapus peran ini? Pengguna dengan peran ini akan kehilangan izin yang berasal dari peran tersebut.') }}"
        data-confirm-label="{{ __('Hapus') }}" data-confirm-variant="danger" data-confirm-icon="warning">
        @csrf
        @method('DELETE')
        <x-button type="submit" variant="outline-danger" class="btn-sm btn-icon" :aria-label="__('Hapus peran').' '.$role->name" :title="__('Hapus peran')">
            <x-action-icon name="trash" />
        </x-button>
    </form>
</div>
