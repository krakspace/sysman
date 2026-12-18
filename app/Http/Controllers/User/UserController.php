<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\SaveUserRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('administrasi.pengguna', [
            'users' => User::with('roles')->orderBy('name')->orderBy('id')->paginate(12)->withPath(route('admin.users.index')),
            'newUser' => new User(['is_active' => true]),
        ]);
    }

    public function create(): View
    {
        return $this->index()->with('showCreateUser', true);
    }

    public function store(SaveUserRequest $request): RedirectResponse
    {
        try {
            User::create([...$request->validated(), 'is_active' => true, 'password' => Str::password()]);
        } catch (UniqueConstraintViolationException $exception) {
            $request->reportDuplicate($exception);
        }

        return redirect()->route('admin.users.index')->with('status', 'Pengguna berhasil ditambahkan.');
    }

    public function edit(User $user): View
    {
        return $this->index()->with([
            'editingUser' => $user->load('roles'),
            'roles' => Role::where('guard_name', 'web')->orderBy('name')->get(),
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
            DB::transaction(function () use ($user, $attributes, $roleIds, $editingOwnAccount): void {
                $user = User::query()->lockForUpdate()->findOrFail($user->getKey());
                if (! $user->isAdministrator()) {
                    unset($attributes['password']);
                }
                $user->update($attributes);

                if ($roleIds === null) {
                    return;
                }

                $roles = Role::where('guard_name', 'web')->whereKey(array_values($roleIds))->get();
                if ($roles->count() !== count($roleIds)) {
                    throw ValidationException::withMessages(['role_ids' => __('Pilih peran yang tersedia untuk akun utama.')]);
                }
                if ($editingOwnAccount && $roles->whereIn('name', User::ADMIN_ROLES)->isEmpty()) {
                    throw ValidationException::withMessages(['role_ids' => __('Peran Super Admin harus tetap terpasang pada akun yang sedang digunakan.')]);
                }

                $user->syncRoles($roles->merge($user->roles->where('guard_name', '!=', 'web')));
            });
        } catch (UniqueConstraintViolationException $exception) {
            $request->reportDuplicate($exception);
        }

        return redirect()->route('admin.users.index')->with('status', 'Pengguna berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user('web')), 403);

        DB::transaction(fn () => $user->delete());

        return redirect()->route('admin.users.index')->with('status', 'Pengguna berhasil dihapus.');
    }
}
