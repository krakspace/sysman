<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\SaveUserRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\AdminActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:180'],
            'role' => ['nullable', 'uuid'],
            'status' => ['nullable', 'in:aktif,nonaktif'],
        ]);
        $search = $filters['q'] ?? '';
        $role = $filters['role'] ?? '';
        $status = $filters['status'] ?? '';
        $roles = Role::where('guard_name', 'web')->orderBy('name')->get();

        $users = User::with('roles')
            ->when($search !== '', fn (Builder $users) => $users->where(fn (Builder $fields) => $fields
                ->whereLike('name', "%{$search}%")->orWhereLike('username', "%{$search}%")
                ->orWhereLike('email', "%{$search}%")->orWhereLike('employee_code', "%{$search}%")))
            ->when($role !== '', fn (Builder $users) => $users->whereHas('roles', fn (Builder $roles) => $roles->whereKey($role)->where('guard_name', 'web')))
            ->when($status !== '', fn (Builder $users) => $users->where('is_active', $status === 'aktif'))
            ->orderBy('name')->orderBy('id')->paginate(12)->withPath(route('admin.users.index'))->appends($filters);

        return view('administrasi.pengguna', [
            'users' => $users,
            'roles' => $roles,
            'filters' => array_filter($filters, fn ($value): bool => filled($value)),
            'search' => $search,
            'roleFilter' => $role,
            'statusFilter' => $status,
            'newUser' => new User(['is_active' => true]),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->index($request)->with('showCreateUser', true);
    }

    public function store(SaveUserRequest $request): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request): void {
                $user = User::create([...$request->validated(), 'is_active' => true, 'password' => Str::password()]);
                AdminActivity::record($request->user('web'), 'user', $user->id, $user->name, 'created', after: AdminActivity::userSnapshot($user));
            });
        } catch (UniqueConstraintViolationException $exception) {
            $request->reportDuplicate($exception);
        }

        return redirect()->route('admin.users.index', $request->only(['q', 'role', 'status']))->with('status', 'Pengguna berhasil ditambahkan.');
    }

    public function edit(Request $request, User $user): View
    {
        return $this->index($request)->with([
            'editingUser' => $user->load('roles'),
        ]);
    }

    public function update(SaveUserRequest $request, User $user): RedirectResponse
    {
        if ($user->is($request->user('web')) && ! $request->boolean('is_active')) {
            throw ValidationException::withMessages(['is_active' => __('Akun yang sedang digunakan harus tetap aktif.')]);
        }

        $attributes = $request->validated();
        if (($attributes['password'] ?? null) === null) {
            unset($attributes['password']);
        }
        $roleIds = isset($attributes['role_ids']) ? array_filter($attributes['role_ids']) : null;
        unset($attributes['role_ids']);
        $editingOwnAccount = $user->is($request->user('web'));

        try {
            DB::transaction(function () use ($request, $user, $attributes, $roleIds, $editingOwnAccount): void {
                $user = User::query()->lockForUpdate()->findOrFail($user->getKey());
                $before = AdminActivity::userSnapshot($user);
                if (! $user->isAdministrator()) {
                    unset($attributes['password']);
                }
                $user->update($attributes);

                if ($roleIds !== null) {
                    $roles = Role::where('guard_name', 'web')->whereKey(array_values($roleIds))->get();
                    if ($roles->count() !== count($roleIds)) {
                        throw ValidationException::withMessages(['role_ids' => __('Pilih peran yang tersedia untuk akun utama.')]);
                    }
                    if ($editingOwnAccount && $roles->whereIn('name', User::ADMIN_ROLES)->isEmpty()) {
                        throw ValidationException::withMessages(['role_ids' => __('Peran Super Admin harus tetap terpasang pada akun yang sedang digunakan.')]);
                    }

                    $user->syncRoles($roles->merge($user->roles->where('guard_name', '!=', 'web')));
                }
                $after = AdminActivity::userSnapshot($user);
                if ($user->wasChanged('password')) {
                    $after['password_changed'] = true;
                }
                AdminActivity::record($request->user('web'), 'user', $user->id, $user->name, 'updated', $before, $after);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $request->reportDuplicate($exception);
        }

        return redirect()->route('admin.users.index', $request->only(['q', 'role', 'status', 'page']))->with('status', 'Pengguna berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user('web')), 403);

        DB::transaction(function () use ($request, $user): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            AdminActivity::record($request->user('web'), 'user', $user->id, $user->name, 'deleted', AdminActivity::userSnapshot($user));
            $user->delete();
        });

        return redirect()->route('admin.users.index', $request->only(['q', 'role', 'status']))->with('status', 'Pengguna berhasil dihapus.');
    }
}
