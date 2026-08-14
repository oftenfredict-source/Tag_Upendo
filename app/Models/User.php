<?php

namespace App\Models;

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
    ];

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function scopeStaffOrLeaders($query)
    {
        return $query->where(function ($q) {
            $q->whereIn('role', ['admin', 'pastor', 'secretary'])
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
        if ($this->isAdmin() || $this->isPastor() || $this->isSecretary()) {
            return false;
        }

        return $this->role === 'member';
    }

    public function isStaff(): bool
    {
        return $this->isAdmin() || $this->isPastor() || $this->isSecretary();
    }

    public function isFullStaff(): bool
    {
        return $this->isAdmin() || $this->isPastor() || $this->isSecretary();
    }

    public function canManageSettings(): bool
    {
        return $this->isAdmin() || $this->isPastor();
    }

    public function canManageServiceRequests(): bool
    {
        return $this->isAdmin() || $this->isPastor();
    }

    public function canManageMemberRegistrations(): bool
    {
        return $this->isAdmin() || $this->isPastor();
    }

    public function canSubmitOwnServiceRequests(): bool
    {
        return $this->isMember() || $this->isSecretary();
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
}
