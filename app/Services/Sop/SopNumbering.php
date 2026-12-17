<?php

namespace App\Services\Sop;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SopNumbering
{
    public static function prefix(string $organization): string
    {
        $code = strtoupper(Str::slug($organization));

        return 'KM_'.(substr($code, 0, 32) ?: 'UMUM').'_';
    }

    public static function format(string $prefix, int $sequence): string
    {
        return $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    public static function sequence(string $number, string $prefix): ?int
    {
        $suffix = substr($number, strlen($prefix));

        return ctype_digit($suffix) ? (int) $suffix : null;
    }

    /** @return array<string, array{code: string, name: string, last: ?string, next: ?string}> */
    public function overview(bool $usesSimsop): array
    {
        $organizations = $this->organizations($usesSimsop);
        $column = $usesSimsop ? 'code' : 'number';
        $counters = $usesSimsop ? collect() : DB::table('sop_number_sequences')->pluck('last_number', 'prefix');
        $highest = [];
        $lastNumbers = [];
        $usedNumbers = [];

        $numbers = DB::table('sops')->whereRaw("substr({$column}, 1, 3) = ?", ['KM_'])->select($column)->distinct();
        foreach ($numbers->cursor() as $document) {
            $number = $document->{$column};
            $prefix = substr($number, 0, strrpos($number, '_') + 1);
            $sequence = self::sequence($number, $prefix);
            if (! isset($organizations[$prefix]) || $sequence === null) {
                continue;
            }

            if (! $usesSimsop && (int) $counters->get($prefix) > 0) {
                $usedNumbers[$number] = true;
            }

            if ($sequence > ($highest[$prefix] ?? -1)
                || ($sequence === $highest[$prefix] && strcmp($number, $lastNumbers[$prefix]) < 0)) {
                $highest[$prefix] = $sequence;
                $lastNumbers[$prefix] = $number;
            }
        }

        $rows = [];
        foreach ($organizations as $prefix => $name) {
            $code = substr($prefix, 3, -1);
            $last = (int) $counters->get($prefix) ?: ($highest[$prefix] ?? 0);
            do {
                $next = $last === PHP_INT_MAX ? null : self::format($prefix, ++$last);
            } while ($next !== null && isset($usedNumbers[$next]));

            $rows[$code] = ['code' => $code, 'name' => $name, 'last' => $lastNumbers[$prefix] ?? null, 'next' => $next];
        }

        return $rows;
    }

    /** @return array<string, string> */
    private function organizations(bool $usesSimsop): array
    {
        $organizations = [];
        foreach (SopQueries::organizationNames() as $code => $name) {
            $organizations[self::prefix((string) $code)] = $name;
        }

        $documents = DB::table('sops')->select('organization_id')->orderBy('organization_id');
        if ($usesSimsop) {
            $documents->addSelect('organization_code', 'organization_name')->orderBy('organization_code')->orderBy('organization_name');
        }

        foreach ($documents->distinct()->get() as $unit) {
            $code = ($unit->organization_code ?? null) ?: (string) $unit->organization_id;
            $organizations[self::prefix($code)] ??= ($unit->organization_name ?? null) ?: ($code ?: __('Umum'));
        }

        $accounts = DB::table('users')->where('is_active', true)->select('organization_code', 'organization_id')->distinct()->get();
        foreach ($accounts as $unit) {
            $code = $usesSimsop ? ($unit->organization_code ?: $unit->organization_id) : ($unit->organization_id ?? $unit->organization_code);
            if (filled($code)) {
                $organizations[self::prefix($code)] ??= $code;
            }
        }

        ksort($organizations, SORT_NATURAL);

        return $organizations;
    }
}
