<?php

namespace App\Usecase\Ops;

use App\Constants\UserConst;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class CentralAuthUsecase
{
    public function appCode(): string
    {
        return (string) env('CENTRAL_AUTH_APP_CODE', 'virtual_rinonet');
    }

    public function isEnabled(): bool
    {
        return (bool) config('database.connections.central_auth.database');
    }

    public function authenticateAndSyncShadow(string $login, string $password): ?User
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $identifier = mb_strtolower(trim($login));

        try {
            $central = DB::connection('central_auth');

            $centralUser = $central->table('users')
                ->whereNull('deleted_at')
                ->where('is_active', true)
                ->where(function ($q) use ($identifier) {
                    $q->whereRaw('LOWER(username) = ?', [$identifier])
                        ->orWhereRaw('LOWER(email) = ?', [$identifier]);
                })
                ->first();

            if (! $centralUser || ! Hash::check($password, (string) $centralUser->password)) {
                return null;
            }

            $appId = $central->table('apps')->where('code', $this->appCode())->value('id');
            $appAccess = $appId
                ? $central->table('user_app_access')
                    ->where('user_id', $centralUser->id)
                    ->where('app_id', $appId)
                    ->where('is_active', true)
                    ->first()
                : null;

            if (! $centralUser->is_superadmin && ! $appAccess) {
                return null;
            }

            $role = $appAccess->role ?? ($centralUser->is_superadmin ? 'superadmin' : 'teknisi');
            $roleDef = $appId
                ? $central->table('app_roles')
                    ->where('app_id', $appId)
                    ->where('role_code', $role)
                    ->first()
                : null;

            $roleLevel = $roleDef ? (int) $roleDef->access_level : ($centralUser->is_superadmin ? 1 : 2);
            $accessType = ($centralUser->is_superadmin || $roleLevel === 1)
                ? UserConst::SUPERADMIN
                : 2;

            $permissions = $roleDef ? (json_decode((string) $roleDef->permissions, true) ?: []) : [];
            if ($centralUser->is_superadmin && $permissions === []) {
                $permissions = ['attendance.self', 'attendance.manage', 'logbook.work', 'logbook.manage', 'inventory.request', 'inventory.manage', 'payroll.manage', 'team.manage'];
            }

            session([
                'vr_role' => $role,
                'vr_permissions' => $permissions,
            ]);

            $central->table('users')->where('id', $centralUser->id)->update(['last_login_at' => now()]);

            return $this->syncLocalShadow(
                username: (string) $centralUser->username,
                fullName: (string) $centralUser->name,
                email: (string) $centralUser->email,
                passwordHash: (string) $centralUser->password,
                accessType: $accessType
            );
        } catch (\Throwable $e) {
            Log::error('VirtualRinoNet CentralAuth authenticate failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Validasi ulang status aktif & muat ulang role/permissions dari central_auth
     * saat sesi baru bangun lewat cookie Remember-Me (auto-login).
     */
    public function refreshSessionFromCentral(User $localUser): bool
    {
        if (! $this->isEnabled()) {
            return true;
        }

        try {
            $central = DB::connection('central_auth');
            $centralUser = $central->table('users')
                ->whereNull('deleted_at')
                ->where('is_active', true)
                ->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $localUser->email)])
                ->first();

            if (! $centralUser) {
                return false;
            }

            $appId = $central->table('apps')->where('code', $this->appCode())->value('id');
            $appAccess = $appId
                ? $central->table('user_app_access')
                    ->where('user_id', $centralUser->id)
                    ->where('app_id', $appId)
                    ->where('is_active', true)
                    ->first()
                : null;

            if (! $centralUser->is_superadmin && ! $appAccess) {
                return false;
            }

            // Jika password di central_auth berubah (reset/ganti PW), putus sesi auto-login lama
            $expectedMarker = self::shadowPasswordMarker((string) $centralUser->password);
            $localPw = (string) $localUser->password;
            if (str_starts_with($localPw, '!central_auth_only!:') && ! hash_equals($expectedMarker, $localPw)) {
                return false;
            }

            $role = $appAccess->role ?? ($centralUser->is_superadmin ? 'superadmin' : 'teknisi');
            $roleDef = $appId
                ? $central->table('app_roles')
                    ->where('app_id', $appId)
                    ->where('role_code', $role)
                    ->first()
                : null;

            $permissions = $roleDef ? (json_decode((string) $roleDef->permissions, true) ?: []) : [];
            if ($centralUser->is_superadmin && $permissions === []) {
                $permissions = ['attendance.self', 'attendance.manage', 'logbook.work', 'logbook.manage', 'inventory.view_basic', 'inventory.manage', 'finance.full_view', 'payroll.manage', 'audit.view'];
            }

            session([
                'vr_role' => $role,
                'vr_permissions' => $permissions,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('VirtualRinoNet CentralAuth rehydrate warning: '.$e->getMessage());

            return true;
        }
    }

    /**
     * Verifikasi & konsumsi token impersonation sekali pakai dari Central Portal.
     */
    public function consumeImpersonationToken(string $plainToken): ?array
    {
        if (! $this->isEnabled() || strlen($plainToken) < 32) {
            return null;
        }

        try {
            $central = DB::connection('central_auth');
            $appId = $central->table('apps')->where('code', $this->appCode())->value('id');
            if (! $appId) {
                return null;
            }

            $tokenHash = hash('sha256', $plainToken);
            $now = now();

            $tokenRow = $central->table('impersonation_tokens')
                ->where('token_hash', $tokenHash)
                ->where('app_id', $appId)
                ->whereNull('used_at')
                ->where('expires_at', '>', $now)
                ->first();

            if (! $tokenRow) {
                return null;
            }

            // Konsumsi secara atomik agar token tidak pernah bisa dipakai ulang (anti-replay).
            $claimed = $central->table('impersonation_tokens')
                ->where('id', $tokenRow->id)
                ->whereNull('used_at')
                ->update(['used_at' => $now]);

            if ($claimed !== 1) {
                return null;
            }

            $centralUser = $central->table('users')
                ->where('id', $tokenRow->target_user_id)
                ->whereNull('deleted_at')
                ->where('is_active', true)
                ->first();

            if (! $centralUser) {
                return null;
            }

            $appAccess = $central->table('user_app_access')
                ->where('user_id', $centralUser->id)
                ->where('app_id', $appId)
                ->where('is_active', true)
                ->first();

            if (! $centralUser->is_superadmin && ! $appAccess) {
                return null;
            }

            $role = $appAccess->role ?? ($centralUser->is_superadmin ? 'superadmin' : 'teknisi');
            $roleDef = $central->table('app_roles')
                ->where('app_id', $appId)
                ->where('role_code', $role)
                ->first();

            $roleLevel = $roleDef ? (int) $roleDef->access_level : ($centralUser->is_superadmin ? 1 : 2);
            $accessType = ($centralUser->is_superadmin || $roleLevel === 1)
                ? UserConst::SUPERADMIN
                : 2;

            $permissions = $roleDef ? (json_decode((string) $roleDef->permissions, true) ?: []) : [];
            if ($centralUser->is_superadmin && $permissions === []) {
                $permissions = ['attendance.self', 'attendance.manage', 'logbook.work', 'logbook.manage', 'inventory.view_basic', 'inventory.manage', 'finance.full_view', 'payroll.manage', 'audit.view'];
            }

            $localUser = $this->syncLocalShadow(
                username: (string) $centralUser->username,
                fullName: (string) $centralUser->name,
                email: (string) $centralUser->email,
                passwordHash: (string) $centralUser->password,
                accessType: $accessType
            );

            return [
                'user' => $localUser,
                'role' => $role,
                'permissions' => $permissions,
                'actor_username' => (string) $tokenRow->actor_username,
                'mode' => in_array($tokenRow->mode, ['readonly', 'write'], true) ? $tokenRow->mode : 'readonly',
            ];
        } catch (\Throwable $e) {
            Log::error('VirtualRinoNet impersonation consume failed: '.$e->getMessage());

            return null;
        }
    }

    public function writeThroughEmployee(string $username, string $fullName, string $email, string $roleCode, ?string $plainPassword = null): array
    {
        $cleanUser = trim($username);
        $cleanEmail = mb_strtolower(trim($email));
        $now = now();

        $central = DB::connection('central_auth');
        $appId = $central->table('apps')->where('code', $this->appCode())->value('id');
        if (! $appId) {
            throw new \RuntimeException("App code '{$this->appCode()}' belum terdaftar di central_auth.");
        }

        $existing = $central->table('users')
            ->whereNull('deleted_at')
            ->where(function ($q) use ($cleanUser, $cleanEmail) {
                $q->whereRaw('LOWER(username) = ?', [mb_strtolower($cleanUser)])
                    ->orWhereRaw('LOWER(email) = ?', [$cleanEmail]);
            })
            ->first();

        if ($existing) {
            $centralUserId = (int) $existing->id;
            $passwordHash = (string) $existing->password;
            $resolvedUsername = (string) $existing->username;
            $resolvedEmail = (string) $existing->email;
            $attached = true;
        } else {
            $passwordHash = Hash::make($plainPassword ?: UserConst::DEFAULT_PASSWORD);
            $centralUserId = (int) $central->table('users')->insertGetId([
                'username' => $cleanUser,
                'email' => $cleanEmail,
                'name' => trim($fullName),
                'password' => $passwordHash,
                'access_type' => 2,
                'is_superadmin' => false,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $resolvedUsername = $cleanUser;
            $resolvedEmail = $cleanEmail;
            $attached = false;
        }

        $central->table('user_app_access')->updateOrInsert(
            ['user_id' => $centralUserId, 'app_id' => $appId],
            ['role' => $roleCode, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]
        );

        $localUser = $this->syncLocalShadow(
            username: $resolvedUsername,
            fullName: $fullName,
            email: $resolvedEmail,
            passwordHash: $passwordHash,
            accessType: $roleCode === 'superadmin' ? UserConst::SUPERADMIN : 2
        );

        return [
            'local_user_id' => $localUser->id,
            'username' => $resolvedUsername,
            'email' => $resolvedEmail,
            'attached_existing' => $attached,
        ];
    }

    public function setAppAccessActive(string $username, string $email, bool $active): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        try {
            $central = DB::connection('central_auth');
            $appId = $central->table('apps')->where('code', $this->appCode())->value('id');
            if (! $appId) {
                return;
            }
            $uid = $central->table('users')
                ->whereRaw('LOWER(username) = ?', [mb_strtolower(trim($username))])
                ->orWhereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])
                ->value('id');
            if ($uid) {
                $central->table('user_app_access')
                    ->where('user_id', $uid)
                    ->where('app_id', $appId)
                    ->update(['is_active' => $active, 'updated_at' => now()]);
            }
        } catch (\Throwable $e) {
            Log::warning('VirtualRinoNet setAppAccessActive failed: '.$e->getMessage());
        }
    }

    public function getAppRoles(): array
    {
        if (! $this->isEnabled()) {
            return [];
        }

        try {
            $central = DB::connection('central_auth');
            $appId = $central->table('apps')->where('code', $this->appCode())->value('id');
            if (! $appId) {
                return [];
            }

            return $central->table('app_roles')
                ->where('app_id', $appId)
                ->orderBy('access_level')
                ->orderBy('role_name')
                ->get()
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function can(string $permission): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }
        if ((int) $user->access_type === UserConst::SUPERADMIN) {
            return true;
        }
        $perms = session('vr_permissions', []);

        return is_array($perms) && in_array($permission, $perms, true);
    }

    public static function shadowPasswordMarker(string $centralPasswordHash): string
    {
        return '!central_auth_only!:'.substr(hash('sha256', $centralPasswordHash), 0, 16);
    }

    private function syncLocalShadow(string $username, string $fullName, string $email, string $passwordHash, int $accessType): User
    {
        $now = now();
        $shadowMarker = self::shadowPasswordMarker($passwordHash);
        $local = DB::table('users')
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
            ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($username)])
            ->first();

        if ($local) {
            DB::table('users')->where('id', $local->id)->update([
                'name' => $username,
                'email' => $email,
                'password' => $shadowMarker,
                'access_type' => $accessType,
                'is_active' => true,
                'deleted_at' => null,
                'updated_at' => $now,
            ]);
            $user = User::findOrFail($local->id);
        } else {
            $newId = DB::table('users')->insertGetId([
                'name' => $username,
                'email' => $email,
                'password' => $shadowMarker,
                'access_type' => $accessType,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $user = User::findOrFail($newId);
        }

        // Ensure shadow employee row exists for this user
        $emp = DB::table('employees')
            ->where('user_id', $user->id)
            ->orWhereRaw('LOWER(username) = ?', [mb_strtolower($username)])
            ->first();

        if (! $emp) {
            DB::table('employees')->insert([
                'user_id' => $user->id,
                'username' => $username,
                'full_name' => $fullName ?: $username,
                'email' => $email,
                'needs_attendance' => $accessType !== UserConst::SUPERADMIN,
                'is_technician' => false,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } elseif (! $emp->user_id) {
            DB::table('employees')->where('id', $emp->id)->update(['user_id' => $user->id, 'updated_at' => $now]);
        }

        return $user;
    }
}
