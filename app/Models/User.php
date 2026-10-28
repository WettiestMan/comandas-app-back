<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\QueuedResetPassword;
use Database\Factories\UserFactory;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

#[Fillable(['name', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token', 'token_version'])]
class User extends Authenticatable implements CanResetPasswordContract, JWTSubject
{
    /** @use HasFactory<UserFactory> */
    use CanResetPassword, HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the identifier that will be stored in
     * the subject claim of the JWT
     *
     * @return mixed user's identifier as an int
     */
    public function getJWTIdentifier(): mixed
    {
        return $this->getKey();
    }

    /**
     * Return a key-value array, containing any custom
     * claims to be added to the JWT
     *
     * @return array extra claims from the JWT
     */
    public function getJWTCustomClaims(): array
    {
        return [
            'token_version' => $this->token_version,
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function sendPasswordResetNotification($token)
    {
        $this->notify(new QueuedResetPassword($token));
    }

    public function hasRole(string $role): bool
    {
        return $this->roles->contains('slug', $role);
    }

    public function hasPermission(string $permission): bool
    {
        foreach ($this->roles as $r) {
            if ($r->permissions->contains('slug', $permission)) {
                return true;
            }
        }

        return false;
    }

    public function hasAdministrativeAccess(): bool
    {
        $this->loadMissing('roles.permissions');

        if ($this->hasRole('admin')) {
            return true;
        }

        $permissionIds = Permission::query()->pluck('id')->all();
        if ($permissionIds === []) {
            return false;
        }

        foreach ($this->roles as $role) {
            $rolePermissionIds = $role->permissions->modelKeys();

            if (count($rolePermissionIds) === count($permissionIds)
                && array_diff($permissionIds, $rolePermissionIds) === []) {
                return true;
            }
        }

        return false;
    }
}
