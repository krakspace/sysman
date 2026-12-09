<?php

namespace Database\Seeders;

use App\Http\Middleware\EnsurePageAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Sop\SopVersionWorkflow;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class UserSeeder extends Seeder
{
    private const DEMO_ORGANIZATION = 'ICT';

    public function run(): void
    {
        $demoCredentials = DB::transaction(function (): array {
            $user = User::query()->firstOrCreate(['username' => 'sismen'], function (): array {
                $password = config('auth.seed_admin_password');
                throw_unless(is_string($password) && $password !== '', RuntimeException::class,
                    'Setel SYSMAN_ADMIN_SEED_PASSWORD untuk membuat akun sismen.');

                return [
                    'name' => 'sismen',
                    'email' => 'sismen@gmail.com',
                    'phone_number' => '081234567890',
                    'employee_code' => '',
                    'organization_id' => '',
                    'organization_code' => '',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                    'password' => $password,
                ];
            });

            $user->assignRole(Role::findOrCreate(User::SUPER_ADMIN_ROLE, 'web'));

            return app()->isLocal() ? $this->seedDemoUsers() : [];
        });

        if ($demoCredentials !== []) {
            $this->command?->table(['Peran', 'Email', 'Kata sandi awal'], $demoCredentials);
        }
    }

    /** @return list<array{string, string, string}> */
    private function seedDemoUsers(): array
    {
        $accounts = [
            'Drafter' => SopVersionWorkflow::DRAFT_PAGE,
            'Reviewer' => EnsurePageAccess::SOP_REVIEW,
            'Establisher' => EnsurePageAccess::SOP_ESTABLISH,
        ];
        $library = Permission::findOrCreate(EnsurePageAccess::permission(EnsurePageAccess::SOP_LIBRARY), 'web');
        $credentials = [];

        foreach ($accounts as $roleName => $page) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->givePermissionTo($library, Permission::findOrCreate(EnsurePageAccess::permission($page), 'web'));

            $username = 'demo-'.Str::lower($roleName);
            $email = Str::lower($roleName).'@example.test';
            $password = Str::password(18, symbols: false);
            $user = User::query()->firstOrCreate(['username' => $username, 'email' => $email], [
                'name' => 'Demo '.$roleName,
                'employee_code' => Str::upper($username),
                'organization_id' => self::DEMO_ORGANIZATION,
                'organization_code' => self::DEMO_ORGANIZATION,
                'password' => $password,
                'is_active' => true,
            ]);
            $user->assignRole($role);

            if ($user->wasRecentlyCreated) {
                $credentials[] = [$roleName, $email, $password];
            }
        }

        return $credentials;
    }
}
