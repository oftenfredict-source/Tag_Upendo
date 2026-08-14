<?php

namespace App\Models;

use App\Support\UserPermissions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'username',
        'password',
        'role',
        'has_admin_access',
        'permissions',
        'member_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'member_id' => 'integer',
        'has_admin_access' => 'boolean',
        'permissions' => 'array',
    ];

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function scopeStaffOrLeaders($query)
    {
        return $query->where(function ($q) {
            $q->whereIn('role', ['admin', 'pastor', 'secretary'])
                ->orWhere('has_admin_access', true)
                ->orWhereNotNull('permissions')
                ->orWhereHas('member.leadershipRoles');
        });
    }

    public function hasAdminAccess(): bool
    {
        return $this->role === 'admin' || (bool) $this->has_admin_access;
    }

    public function isAdmin(): bool
    {
        return $this->hasAdminAccess();
    }

    public function isPastor(): bool
    {
        if ($this->role === 'pastor') {
            return true;
        }

        if ($this->member_id) {
            $member = $this->relationLoaded('member')
                ? $this->member
                : $this->member()->with('leadershipRoles')->first();

            return $member?->isPastor() ?? false;
        }

        return false;
    }

    public function isSecretary(): bool
    {
        if ($this->role === 'secretary') {
            return true;
        }

        if ($this->member_id) {
            $member = $this->relationLoaded('member')
                ? $this->member
                : $this->member()->with('leadershipRoles')->first();

            return $member?->isSecretary() ?? false;
        }

        return false;
    }

    public function isMember(): bool
    {
        if ($this->isStaff()) {
            return false;
        }

        return $this->role === 'member';
    }

    public function isStaff(): bool
    {
        if ($this->hasAdminAccess() || $this->role === 'pastor' || $this->role === 'secretary') {
            return true;
        }

        if ($this->isPastor() || $this->isSecretary()) {
            return true;
        }

        return $this->hasAssignedPermissions();
    }

    public function isFullStaff(): bool
    {
        return $this->isStaff();
    }

    public function canManageSettings(): bool
    {
        return $this->hasPermission(UserPermissions::SETTINGS);
    }

    public function canManageServiceRequests(): bool
    {
        return $this->hasPermission(UserPermissions::SERVICE_REQUESTS);
    }

    public function canManageMemberRegistrations(): bool
    {
        return $this->hasPermission(UserPermissions::REGISTRATIONS);
    }

    public function canSubmitOwnServiceRequests(): bool
    {
        return $this->isMember() || $this->isSecretary();
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->hasAdminAccess() || $this->isPastor()) {
            return true;
        }

        return in_array($permission, $this->effectivePermissions(), true);
    }

    public function effectivePermissions(): array
    {
        if ($this->hasAdminAccess() || $this->isPastor()) {
            return UserPermissions::keys();
        }

        $stored = $this->rawPermissions();

        if ($stored !== null) {
            return array_values(array_intersect($stored, UserPermissions::keys()));
        }

        if ($this->isSecretary()) {
            return UserPermissions::defaultsForRole('secretary');
        }

        return [];
    }

    public function hasAssignedPermissions(): bool
    {
        return $this->effectivePermissions() !== [];
    }

    public function hasMemberProfile(): bool
    {
        return (bool) $this->member_id;
    }

    public function memberPortalRouteName(): string
    {
        return $this->isMember() ? 'dashboard' : 'my.portal';
    }

    public function churchRoleLabel(): string
    {
        if ($this->role === 'admin') {
            return __('Administrator');
        }

        if ($this->isPastor()) {
            return __('Pastor');
        }

        if ($this->isSecretary()) {
            return __('Secretary');
        }

        $leaderRoles = $this->member?->leadershipRolesLabel();
        if (filled($leaderRoles)) {
            return $leaderRoles;
        }

        return __('Member');
    }

    public function roleLabel(): string
    {
        $label = $this->churchRoleLabel();

        if ($this->role !== 'admin' && $this->has_admin_access) {
            return $label.' · '.__('Admin access');
        }

        return $label;
    }

    protected function rawPermissions(): ?array
    {
        if (! array_key_exists('permissions', $this->attributes) || $this->attributes['permissions'] === null) {
            return null;
        }

        $decoded = json_decode($this->attributes['permissions'], true);

        return is_array($decoded) ? $decoded : [];
    }
}
