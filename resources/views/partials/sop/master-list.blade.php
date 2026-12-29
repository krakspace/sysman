@if (session('status'))
    <p class="alert alert-success" role="status">{{ __(session('status')) }}</p>
@endif

<section class="card mb-3" aria-labelledby="master-references-heading">
    <header class="card-header d-flex flex-wrap align-items-center gap-2">
        <h2 class="card-title" id="master-references-heading">{{ __('Daftar acuan SOP') }}</h2>
        @if ($canManageEntries)
            <x-action-button class="ms-auto" variant="primary" icon="plus" label="Tambah acuan SOP" :icon-only="false"
                data-bs-toggle="modal" data-bs-target="#master-create-modal" aria-haspopup="dialog" aria-controls="master-create-modal" />
        @endif
    </header>
    <x-data-table labelledby="master-references-heading">
            <thead>
                <tr>
                    @if ($canManageEntries)<th scope="col" class="w-1">{{ __('Aksi') }}</th>@endif
                    <th scope="col">{{ __('Judul acuan') }}</th>
                    <th scope="col">{{ __('Organisasi') }}</th>
                    <th scope="col">{{ __('Nomor SOP') }}</th>
                    <th scope="col">{{ __('Status') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($entries as $entry)
                    <tr>
                        @if ($canManageEntries)
                            <td>
                                <div class="d-flex align-items-center gap-1">
                                    <x-action-button class="btn-sm" icon="pencil" label="Edit acuan"
                                        :aria-label="__('Edit acuan').' '.$entry->title"
                                        data-bs-toggle="modal" :data-bs-target="'#master-edit-'.$entry->id.'-modal'"
                                        aria-haspopup="dialog" :aria-controls="'master-edit-'.$entry->id.'-modal'" />
                                    <form method="post" action="{{ route('sop.master.destroy', $entry->id) }}"
                                        data-confirm-title="{{ __('Yakin ingin menghapus acuan ini?') }}"
                                        data-confirm-detail="{{ __('Acuan akan dihapus dari Master List SOP.') }}"
                                        data-confirm-label="{{ __('Ya, hapus acuan') }}" data-confirm-variant="danger">
                                        @csrf
                                        @method('DELETE')
                                        <x-action-button variant="outline-danger" class="btn-sm" type="submit" icon="trash" label="Hapus acuan"
                                            :aria-label="__('Hapus acuan').' '.$entry->title" />
                                    </form>
                                </div>
                            </td>
                        @endif
                        <th scope="row"><span class="app-truncated-text" data-truncated-text>{{ $entry->title }}</span></th>
                        <td><span class="app-truncated-text" data-truncated-text>{{ $entry->organization_id !== '' ? (\App\Services\Sop\SopQueries::organizationNames()[$entry->organization_id] ?? $entry->organization_id) : '—' }}</span></td>
                        <td>{{ $entry->number ?: '—' }}</td>
                        <td><x-status-badge :status="$entry->availability" /></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $canManageEntries ? 5 : 4 }}" class="p-0"><x-empty-state>{{ __('Daftar acuan masih kosong.') }}</x-empty-state></td></tr>
                @endforelse
            </tbody>
    </x-data-table>
    @if ($entries->hasPages())
        <footer class="card-footer">{{ $entries->links() }}</footer>
    @endif
</section>

<section class="card" aria-labelledby="master-documents-heading">
    <header class="card-header">
        <h2 class="card-title" id="master-documents-heading">{{ __('Dokumen dari SIMSOP') }}</h2>
    </header>
    <x-data-table labelledby="master-documents-heading">
            <thead>
                <tr>
                    <th scope="col">{{ __('Judul SOP') }}</th>
                    <th scope="col">{{ __('Organisasi') }}</th>
                    <th scope="col">{{ __('Nomor SOP') }}</th>
                    @if ($canManageEntries)<th scope="col">{{ __('ID SOP') }}</th>@endif
                    <th scope="col">{{ __('Status') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($documents as $document)
                    <tr>
                        <th scope="row"><span class="app-truncated-text" data-truncated-text>{{ $document->title ?? __('SOP tanpa judul') }}</span></th>
                        <td>
                            <span class="app-truncated-text" data-truncated-text>{{ $document->organization_id ?: '—' }}</span>
                            @if ($canManageEntries && $document->organization_key && $document->organization_key !== $document->organization_id)
                                <span class="d-block small text-secondary">{{ $document->organization_key }}</span>
                            @endif
                        </td>
                        <td>{{ $document->number ?: '—' }}</td>
                        @if ($canManageEntries)<td>{{ $document->id }}</td>@endif
                        <td><x-status-badge :status="$document->availability" /></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $canManageEntries ? 5 : 4 }}" class="p-0"><x-empty-state>{{ __('Belum ada dokumen SOP.') }}</x-empty-state></td></tr>
                @endforelse
            </tbody>
    </x-data-table>
    @if ($documents->hasPages())
        <footer class="card-footer">{{ $documents->links() }}</footer>
    @endif
</section>

@if ($canManageEntries)
    <datalist id="master-organization-options">
        @foreach (\App\Services\Sop\SopQueries::organizationNames() as $code => $name)
            <option value="{{ $code }}" label="{{ $name }}"></option>
        @endforeach
    </datalist>
    @include('partials.sop.master-entry-modal', ['masterEntry' => null])
    @foreach ($entries as $entry)
        @include('partials.sop.master-entry-modal', ['masterEntry' => $entry])
    @endforeach
@endif
