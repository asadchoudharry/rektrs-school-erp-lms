<?php

namespace App\Models;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Models\TenantMembership;
use App\Support\Tenancy\TenantSupportAccess;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

final class User extends Authenticatable implements FilamentUser
{
    use HasFactory;
    use HasApiTokens;
    use Notifiable;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'name',
        'email',
        'password',
        'platform_role',
        'status',
        'email_verified_at',
        'credentials_changed_at',
        'platform_mfa_secret',
        'platform_mfa_recovery_codes',
        'platform_mfa_verified_at',
        'platform_mfa_last_used_step',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'platform_mfa_secret',
        'platform_mfa_recovery_codes',
        'platform_mfa_last_used_step',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'password' => 'hashed',
            'locked_until' => 'immutable_datetime',
            'last_authenticated_at' => 'immutable_datetime',
            'credentials_changed_at' => 'immutable_datetime',
            'platform_mfa_secret' => 'encrypted',
            'platform_mfa_recovery_codes' => 'array',
            'platform_mfa_verified_at' => 'immutable_datetime',
            'platform_mfa_last_used_step' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $user): void {
            $user->id ??= (string) Str::uuid7();
        });
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'platform'
            && $this->isPlatformOperatorReady();
    }

    public function isPlatformOperatorReady(): bool
    {
        return $this->isPlatformIdentity()
            && ($this->status ?? 'active') === 'active'
            && $this->email_verified_at !== null
            && $this->platform_mfa_verified_at !== null;
    }

    public function isPlatformIdentity(): bool
    {
        return is_string($this->platform_role)
            && Str::startsWith($this->platform_role, 'platform_');
    }

    public function tenantMemberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);
    }

    public function hasTenantPermission(string $permission): bool
    {
        if ($this->platform_role === 'platform_super_admin') {
            $tenantId = app(TenantContext::class)->tenantId();

            return app(TenantSupportAccess::class)->allows($tenantId);
        }

        $tenantId = app(TenantContext::class)->tenantId();
        $membership = $this->tenantMemberships()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->first();

        if ($membership === null) {
            return false;
        }

        if (
            $membership->mfa_required_at !== null
            && $membership->mfa_verified_at === null
        ) {
            return false;
        }

        $permissions = $membership->permissions ?? [];

        return in_array('*', $permissions, true)
            || in_array($permission, $permissions, true);
    }
}
