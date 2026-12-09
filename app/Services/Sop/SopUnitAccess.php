<?php

namespace App\Services\Sop;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class SopUnitAccess
{
    private const TABLE = 'sop_version_unit_access';

    public static function grantedQuery(string $organization): Builder
    {
        return DB::table(self::TABLE)->selectRaw('1')->whereColumn('version_id', 'v.id')
            ->where('organization_id', $organization)->whereNotNull('approved_at')
            ->where(fn (Builder $query) => $query->where('kind', 'invitation')
                ->orWhereRaw('upper(v.visibility) = ?', ['PRIVATE']));
    }

    public function selections(?stdClass $document, string $owner, array $organizations, bool $editable, bool $canApprove = false): array
    {
        $rows = $document === null ? collect() : $this->records($document->id);
        $private = $rows->where('kind', 'private')->pluck('organization_id')->all();
        $invitations = $rows->where('kind', 'invitation');
        $options = $editable ? $organizations : [];

        return [
            'owner_id' => $owner,
            'can_edit_private' => $editable,
            'can_invite' => $editable,
            'private_options' => $options,
            'invitation_options' => $options,
            'private_unit_ids' => $private,
            'invited_unit_ids' => $invitations->pluck('organization_id')->all(),
            'active_private_units' => array_map(fn (string $id): string => $organizations[$id] ?? $id, $private),
            'invitations' => $invitations->map(fn (stdClass $row): array => [
                'organization_id' => $row->organization_id,
                'organization_name' => $organizations[$row->organization_id] ?? $row->organization_id,
                'status' => $row->approved_at === null ? 'PENDING' : 'APPROVED',
                'can_approve' => $canApprove && $row->approved_at === null,
                'approve_url' => $canApprove && $row->approved_at === null ? route('sop.review.update', $row->version_id) : null,
            ])->values()->all(),
        ];
    }

    public function sync(stdClass $document, array $input, array $organizations): array
    {
        $rows = $this->records($document->id);
        $before = [
            'private_unit_ids' => $rows->where('kind', 'private')->pluck('organization_id')->all(),
            'invited_unit_ids' => $rows->where('kind', 'invitation')->pluck('organization_id')->all(),
        ];
        $visibility = strtolower($input['visibility'] ?? $document->visibility);
        if ($visibility !== 'private' && ! empty($input['private_unit_ids'])) {
            throw ValidationException::withMessages(['private_unit_ids' => 'Akses privat tambahan berlaku untuk SOP privat.']);
        }
        $after = [
            'private_unit_ids' => $visibility === 'private' ? ($input['private_unit_ids'] ?? $before['private_unit_ids']) : [],
            'invited_unit_ids' => $input['invited_unit_ids'] ?? $before['invited_unit_ids'],
        ];
        $valid = array_map('strval', array_keys($organizations));
        foreach ($after as $field => $units) {
            if (in_array($document->organization_id, $units, true) || (isset($input[$field]) && array_diff($units, $valid) !== [])) {
                throw ValidationException::withMessages([$field => 'Pilih unit tambahan yang valid dan berbeda dari unit pemilik.']);
            }
            sort($units, SORT_STRING);
            $after[$field] = $units;
        }
        if (array_intersect($after['private_unit_ids'], $after['invited_unit_ids']) !== []) {
            throw ValidationException::withMessages(['invited_unit_ids' => 'Unit undangan harus berbeda dari unit yang sudah diberi akses privat.']);
        }
        foreach (['private' => 'private_unit_ids', 'invitation' => 'invited_unit_ids'] as $kind => $field) {
            DB::table(self::TABLE)->where('version_id', $document->id)->where('kind', $kind)
                ->whereIn('organization_id', array_diff($before[$field], $after[$field]))->delete();
            DB::table(self::TABLE)->insert(array_map(fn (string $unit): array => [
                'version_id' => $document->id, 'organization_id' => $unit, 'kind' => $kind,
                'approved_at' => $kind === 'private' ? now() : null,
            ], array_values(array_diff($after[$field], $before[$field]))));
        }

        return $after === $before ? [] : ['before' => $before, 'after' => $after];
    }

    public function copy(string $from, string $to): void
    {
        DB::table(self::TABLE)->insert($this->records($from)
            ->map(fn (stdClass $row): array => [...(array) $row, 'version_id' => $to])->all());
    }

    public function activeUnits(string $version): array
    {
        return $this->records($version)->whereNotNull('approved_at')->pluck('organization_id')->unique()->values()->all();
    }

    public function approve(string $version, string $organization): bool
    {
        $invitation = DB::table(self::TABLE)->where('version_id', $version)->where('kind', 'invitation')
            ->where('organization_id', $organization);
        abort_unless($invitation->exists(), 404);

        return $invitation->whereNull('approved_at')->update(['approved_at' => now()]) === 1;
    }

    /** @return Collection<int, stdClass> */
    private function records(string $version): Collection
    {
        return DB::table(self::TABLE)->where('version_id', $version)->orderBy('organization_id')->get();
    }
}
