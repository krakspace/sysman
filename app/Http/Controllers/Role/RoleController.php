<?php

namespace App\Http\Controllers\Role;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\AdminActivity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(): View
    {
        return view('administrasi.daftar-role', [
            'roles' => Role::where('guard_name', 'web')->orderBy('name')->paginate(25)->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::notIn(User::ADMIN_ROLES)],
        ], [
            'name.not_in' => 'Nama ini digunakan untuk peran Admin.',
        ]);

        $role = DB::transaction(function () use ($request, $validated): Role {
            $role = Role::query()->firstOrCreate(['name' => $validated['name'], 'guard_name' => 'web']);
            if (! $role->wasRecentlyCreated) {
                throw ValidationException::withMessages(['name' => __('Peran dengan nama ini sudah ada.')]);
            }
            AdminActivity::record($request->user('web'), 'role', $role->uuid, $role->name, 'created', after: ['name' => $role->name]);

            return $role;
        });

        return $this->returnToList($request, $role)
            ->with('status', 'Peran berhasil didaftarkan.');
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_unless($role->canBeRenamed(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::notIn(Role::BUILT_IN_NAMES),
                Rule::unique(Role::class, 'name')->where('guard_name', 'web')->ignore($role)],
        ], [
            'name.not_in' => 'Nama ini digunakan untuk peran bawaan.',
            'name.unique' => __('Peran dengan nama ini sudah ada.'),
        ]);

        try {
            DB::transaction(function () use ($request, $role, $validated): void {
                $role = Role::query()->lockForUpdate()->findOrFail($role->getKey());
                abort_unless($role->canBeRenamed(), 403);
                $before = $role->name;
                $role->update(['name' => $validated['name']]);
                AdminActivity::record($request->user('web'), 'role', $role->uuid, $role->name, 'updated', ['name' => $before], ['name' => $role->name]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('Peran dengan nama ini sudah ada.')]);
        }

        return $this->returnToList($request, $role)
            ->with('status', 'Nama peran berhasil diperbarui.');
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        DB::transaction(function () use ($request, $role): void {
            $role = Role::query()->lockForUpdate()->findOrFail($role->getKey());
            abort_unless($role->guard_name === 'web' && ! in_array($role->name, User::ADMIN_ROLES, true), 403);
            AdminActivity::record($request->user('web'), 'role', $role->uuid, $role->name, 'deleted', ['name' => $role->name, 'permissions' => $role->permissions()->orderBy('name')->pluck('name')->all()]);

            $role->delete();
        });

        return $this->returnToList($request)
            ->with('status', 'Peran berhasil dihapus.');
    }

    private function returnToList(Request $request, ?Role $selectedRole = null): RedirectResponse
    {
        if ($request->query('from') === 'matrix-panel') {
            return to_route('admin.users.permissions.index', ['role' => $selectedRole?->uuid]);
        }

        return to_route('admin.roles.index', $request->query('from') === 'matrix' ? ['from' => 'matrix'] : []);
    }
}
