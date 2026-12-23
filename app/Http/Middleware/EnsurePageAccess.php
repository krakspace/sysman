<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsurePageAccess
{
    public const SOP_REVIEW = 'pemeriksaan.antrean-supervisor';

    public const SOP_ESTABLISH = 'penetapan.sop';

    public const SOP_LIBRARY = 'pustaka.sop-berlaku';

    public const SOP_MASTER_LIST = 'pustaka.master-list';

    public const SOP_LIBRARY_ARCHIVE = 'pustaka.arsip-sop';

    public const SOP_LIBRARY_ALL = 'pustaka.seluruh-sop-terbit';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $page = null): Response
    {
        abort_unless(self::allows($request, $page ?? $request->route()->getName()), 403);

        return $next($request);
    }

    public static function allows(Request $request, string $page): bool
    {
        return self::allowsAny($request, self::equivalentPages($page));
    }

    public static function allowsLibraryFilter(Request $request, bool $active): bool
    {
        return self::allowsAny($request, [$active ? self::SOP_LIBRARY : self::SOP_LIBRARY_ARCHIVE, self::SOP_LIBRARY_ALL, self::SOP_REVIEW, self::SOP_ESTABLISH]);
    }

    /** @param list<string> $pages */
    private static function allowsAny(Request $request, array $pages): bool
    {
        $user = $request->user('web');
        if (! $user?->is_active) {
            return false;
        }

        return EnsureSuperAdmin::allows($request) || $user->getPermissionsViaRoles()->where('guard_name', 'web')
            ->whereIn('name', array_map(self::permission(...), array_filter($pages, self::isUserPage(...))))->isNotEmpty();
    }

    public static function isUserPage(string $page): bool
    {
        return ! Str::startsWith($page, ['admin.', 'administrasi.', 'audit.']);
    }

    /** @return array<string, array<string, string>> */
    public static function userPages(): array
    {
        $groups = array_filter(array_map(
            fn (array $items): array => array_filter($items, self::isUserPage(...)),
            config('sidebar'),
        ));
        $groups['Pengelolaan SOP']['Beri keputusan pemeriksaan'] = self::SOP_REVIEW;
        $groups['Pengelolaan SOP']['Dapat ditugaskan untuk penetapan SOP'] = self::SOP_ESTABLISH;
        $groups['Pustaka SOP'] = [
            'Master List SOP' => self::SOP_MASTER_LIST,
            'Lihat SOP berlaku' => self::SOP_LIBRARY,
            'Lihat SOP tidak berlaku' => self::SOP_LIBRARY_ARCHIVE,
        ];

        return $groups;
    }

    /** @return list<string> */
    private static function equivalentPages(string $page): array
    {
        return match ($page) {
            'pengelolaan.dalam-pengajuan' => [$page, 'pengelolaan.perlu-revisi', 'pengelolaan.draf-sop', self::SOP_REVIEW, self::SOP_ESTABLISH],
            'pengelolaan.perlu-revisi' => [$page, 'pengelolaan.draf-sop', 'pengelolaan.dalam-pengajuan', self::SOP_REVIEW],
            self::SOP_LIBRARY => [$page, self::SOP_LIBRARY_ARCHIVE, self::SOP_LIBRARY_ALL, self::SOP_REVIEW, self::SOP_ESTABLISH],
            self::SOP_LIBRARY_ARCHIVE => [$page, self::SOP_LIBRARY_ALL, self::SOP_REVIEW, self::SOP_ESTABLISH],
            self::SOP_LIBRARY_ALL => [$page, self::SOP_LIBRARY, self::SOP_LIBRARY_ARCHIVE, self::SOP_REVIEW, self::SOP_ESTABLISH],
            default => [$page],
        };
    }

    public static function permission(string $page): string
    {
        return 'akses.'.$page;
    }
}
