<?php

namespace App\Http\Controllers\Role;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AdminActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RolePagePermissionController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $rolesQuery = Role::where('guard_name', 'web')->whereNotIn('name', User::ADMIN_ROLES)->orderBy('name');
        $roleId = $request->query('role');
        $groups = EnsurePageAccess::userPages();
        $pages = Arr::flatten($groups);

        if ($request->expectsJson()) {
            $selectedRole = match (true) {
                $roleId === null => $rolesQuery->first(),
                is_string($roleId) && Str::isUuid($roleId) => $rolesQuery->whereKey($roleId)->first(),
                default => null,
            };
            abort_if($selectedRole === null, 404);

            return response()->json([
                'uuid' => $selectedRole->uuid,
                'name' => $selectedRole->name,
                'update_url' => route('admin.users.permissions.update', $selectedRole),
                'pages' => $this->allowedPages($selectedRole, $pages),
            ])->header('Cache-Control', 'private, no-store');
        }

        $roles = $rolesQuery->get();
        $selectedRole = (is_string($roleId) && Str::isUuid($roleId) ? $roles->firstWhere('uuid', $roleId) : null)
            ?? $roles->first();

        return view('administrasi.matriks-izin', [
            'roles' => $roles,
            'selectedRole' => $selectedRole,
            'groups' => $groups,
            'pageCount' => count($pages),
            'allowedPages' => $selectedRole ? $this->allowedPages($selectedRole, $pages) : [],
        ]);
    }

    /**
     * @param  list<string>  $pages
     * @return list<string>
     */
    private function allowedPages(Role $role, array $pages): array
    {
        $selectedPermissions = $role->permissions->where('guard_name', 'web')->pluck('name')->all();
        if (in_array(EnsurePageAccess::permission(EnsurePageAccess::SOP_LIBRARY_ALL), $selectedPermissions, true)) {
            $selectedPermissions[] = EnsurePageAccess::permission(EnsurePageAccess::SOP_LIBRARY);
            $selectedPermissions[] = EnsurePageAccess::permission(EnsurePageAccess::SOP_LIBRARY_ARCHIVE);
        }

        return array_values(array_filter($pages, fn (string $page): bool => in_array(
            EnsurePageAccess::permission($page), $selectedPermissions, true,
        )));
    }

    public function update(Request $request, Role $role): JsonResponse|RedirectResponse
    {
        abort_unless($role->guard_name === 'web' && ! in_array($role->name, User::ADMIN_ROLES, true), 403);
        $pages = Arr::flatten(EnsurePageAccess::userPages());
        $validated = $request->validate([
            'pages' => ['sometimes', 'array', 'list'],
            'pages.*' => ['required', 'string', 'distinct', Rule::in($pages)],
        ], [
            'pages.*.distinct' => __('Izin yang sama sudah dipilih.'),
        ]);

        $changed = DB::transaction(function () use ($request, $role, $pages, $validated): bool {
            $role = Role::query()->lockForUpdate()->findOrFail($role->getKey());
            abort_unless($role->guard_name === 'web' && ! in_array($role->name, User::ADMIN_ROLES, true), 403);
            $managedPermissions = array_map(EnsurePageAccess::permission(...), [...$pages, EnsurePageAccess::SOP_LIBRARY_ALL]);
            $permissions = $role->permissions->reject(fn (Permission $permission): bool => $permission->guard_name === 'web'
                && in_array($permission->name, $managedPermissions, true));

            foreach ($validated['pages'] ?? [] as $page) {
                $permissions->push(Permission::query()->firstOrCreate([
                    'name' => EnsurePageAccess::permission($page),
                    'guard_name' => 'web',
                ]));
            }

            if ($permissions->diff($role->permissions)->isEmpty() && $role->permissions->diff($permissions)->isEmpty()) {
                return false;
            }

            $before = $role->permissions->pluck('name')->sort()->values()->all();
            $role->syncPermissions($permissions);
            AdminActivity::record($request->user('web'), 'permission', $role->uuid, $role->name, 'updated', ['permissions' => $before], ['permissions' => $permissions->pluck('name')->sort()->values()->all()]);

            return true;
        });

        $message = $changed ? 'Izin akses peran berhasil diperbarui.' : 'Pilihan izin ini sudah tersimpan.';

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : redirect()->route('admin.users.permissions.index', ['role' => $role->uuid])->with('status', $message);
    }
}
