<?php

namespace App\Services\Settings;

use App\Exceptions\BusinessConflictException;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\UniqueSlug;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccessSettingsService
{
    /**
     * @var list<string>
     */
    public const SYSTEM_ROLE_SLUGS = [
        'admin',
        'supervisor',
        'mesero',
        'cajero',
        'cocina_caliente',
        'cocina_fria',
        'barra',
        'almacen',
    ];

    public const MANAGE_USERS_PERMISSION = 'usuarios.administrar';

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function users(array $filters = []): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $pageSize = max(1, min(100, (int) ($filters['page_size'] ?? 10)));

        $query = User::query()
            ->with('roles')
            ->orderBy('name')
            ->orderBy('id');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        /** @var LengthAwarePaginator<int, User> $paginator */
        $paginator = $query->paginate($pageSize, ['*'], 'page', $page);

        return [
            'items' => collect($paginator->items())->map(fn (User $user) => $this->userPayload($user))->values()->all(),
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'page_size' => $paginator->perPage(),
            'total_pages' => $paginator->lastPage(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createUser(array $payload): array
    {
        return DB::transaction(function () use ($payload): array {
            $user = User::query()->create([
                'name' => $payload['name'],
                'email' => $payload['email'],
                'password' => $payload['password'],
                'is_active' => (bool) ($payload['is_active'] ?? true),
            ]);
            $user->roles()->sync($this->roleIds($payload));

            return $this->userPayload($user->fresh('roles'));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateUser(User $user, array $payload, ?User $actor = null): array
    {
        return DB::transaction(function () use ($user, $payload, $actor): array {
            $isActive = (bool) ($payload['is_active'] ?? $user->is_active);
            $roleIds = $this->roleIds($payload);

            if ($actor instanceof User && (int) $actor->id === (int) $user->id && ! $isActive) {
                throw new BusinessConflictException('No puedes desactivar tu propio usuario.');
            }

            $wasActive = (bool) $user->is_active;
            $this->guardLastAdministrator($user, $isActive, $roleIds);

            $attributes = [
                'name' => $payload['name'],
                'email' => $payload['email'],
                'is_active' => $isActive,
            ];

            if (filled($payload['password'] ?? null)) {
                $attributes['password'] = $payload['password'];
            }

            $user->fill($attributes)->save();

            if (filled($payload['password'] ?? null) || ($wasActive && ! $isActive)) {
                $user->token_version = $user->token_version + 1;
                $user->save();
            }

            $user->roles()->sync($roleIds);

            return $this->userPayload($user->fresh('roles'));
        });
    }

    public function deleteUser(User $user, ?User $actor = null): void
    {
        if ($actor instanceof User && (int) $actor->id === (int) $user->id) {
            throw new BusinessConflictException('No puedes eliminar tu propio usuario.');
        }

        $this->guardLastAdministrator($user, false, []);

        $user->roles()->detach();
        $user->delete();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function roles(): array
    {
        return Role::query()
            ->with('permissions')
            ->withCount('users')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (Role $role) => $this->rolePayload($role))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createRole(array $payload): array
    {
        return DB::transaction(function () use ($payload): array {
            $role = Role::query()->create([
                'name' => $payload['name'],
                'slug' => $this->uniqueRoleSlug($payload['name']),
                'description' => $payload['description'] ?? null,
            ]);
            $role->permissions()->sync($this->permissionIds($payload));

            return $this->rolePayload($role->fresh(['permissions'])->loadCount('users'));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateRole(Role $role, array $payload): array
    {
        return DB::transaction(function () use ($role, $payload): array {
            $role->fill([
                'name' => $payload['name'],
                'description' => $payload['description'] ?? null,
            ])->save();
            $role->permissions()->sync($this->permissionIds($payload));

            if ($this->isSystem($role) && ! $role->permissions()->where('slug', self::MANAGE_USERS_PERMISSION)->exists()) {
                $this->assertAnotherAdministratorExists();
            }

            return $this->rolePayload($role->fresh(['permissions'])->loadCount('users'));
        });
    }

    public function deleteRole(Role $role): void
    {
        if ($this->isSystem($role)) {
            throw new BusinessConflictException('No se puede eliminar un rol del sistema.');
        }

        if ($role->users()->exists()) {
            throw new BusinessConflictException('No se puede eliminar: hay usuarios asignados a este rol.');
        }

        $role->permissions()->detach();
        $role->delete();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function permissions(): array
    {
        return Permission::query()
            ->with('roles:id')
            ->orderBy('group')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (Permission $permission) => $this->permissionPayload($permission))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function userPayload(User $user): array
    {
        $user->loadMissing('roles');

        return [
            'id' => (string) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'roles' => $user->roles
                ->map(fn (Role $role) => [
                    'id' => (string) $role->id,
                    'code' => $this->roleCode($role),
                    'name' => $role->name,
                ])
                ->values()
                ->all(),
            'role_ids' => $user->roles->map(fn (Role $role) => (string) $role->id)->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rolePayload(Role $role): array
    {
        $role->loadMissing('permissions');

        return [
            'id' => (string) $role->id,
            'code' => $this->roleCode($role),
            'name' => $role->name,
            'slug' => $role->slug,
            'description' => $role->description ?? '',
            'is_system' => $this->isSystem($role),
            'user_count' => (int) ($role->users_count ?? $role->users()->count()),
            'permission_ids' => $role->permissions->map(fn (Permission $permission) => (string) $permission->id)->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function permissionPayload(Permission $permission): array
    {
        $permission->loadMissing('roles');

        return [
            'id' => (string) $permission->id,
            'name' => $permission->name,
            'slug' => $permission->slug,
            'group' => $permission->group,
            'description' => $permission->description ?? '',
            'role_ids' => $permission->roles->map(fn (Role $role) => (string) $role->id)->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<int>
     */
    private function roleIds(array $payload): array
    {
        return collect($payload['role_ids'] ?? [])
            ->map(fn (mixed $id): int => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<int>
     */
    private function permissionIds(array $payload): array
    {
        return collect($payload['permission_ids'] ?? [])
            ->map(fn (mixed $id): int => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $roleIds
     */
    private function guardLastAdministrator(User $user, bool $willBeActive, array $roleIds): void
    {
        if (! $this->userHasManageUsers($user)) {
            return;
        }

        $keepsAccess = $willBeActive && $this->roleIdsGrantManageUsers($roleIds);
        if ($keepsAccess) {
            return;
        }

        $this->assertAnotherAdministratorExists($user->id);
    }

    private function assertAnotherAdministratorExists(?int $ignoreUserId = null): void
    {
        $query = User::query()
            ->where('is_active', true)
            ->whereHas('roles.permissions', fn ($builder) => $builder->where('slug', self::MANAGE_USERS_PERMISSION));

        if ($ignoreUserId !== null) {
            $query->where('id', '!=', $ignoreUserId);
        }

        if (! $query->exists()) {
            throw new BusinessConflictException('Debe quedar al menos un administrador activo.');
        }
    }

    private function userHasManageUsers(User $user): bool
    {
        $user->loadMissing('roles.permissions');

        return $user->hasPermission(self::MANAGE_USERS_PERMISSION);
    }

    /**
     * @param  list<int>  $roleIds
     */
    private function roleIdsGrantManageUsers(array $roleIds): bool
    {
        if ($roleIds === []) {
            return false;
        }

        return Role::query()
            ->whereIn('id', $roleIds)
            ->whereHas('permissions', fn ($builder) => $builder->where('slug', self::MANAGE_USERS_PERMISSION))
            ->exists();
    }

    private function uniqueRoleSlug(string $name): string
    {
        return UniqueSlug::make($name, fn (string $slug): bool => Role::query()->where('slug', $slug)->exists(), 'rol');
    }

    private function isSystem(Role $role): bool
    {
        return in_array($role->slug, self::SYSTEM_ROLE_SLUGS, true);
    }

    private function roleCode(Role $role): string
    {
        return Str::upper($role->slug);
    }
}
