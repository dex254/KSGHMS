<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

/**
 * A registered KSG staff member (the Staff Database).
 */
#[Fillable([
    'staff_number', 'name', 'email', 'phone', 'department', 'job_title', 'is_active',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /** Emails are stored and matched in lowercase. */
    protected function setEmailAttribute(string $value): void
    {
        $this->attributes['email'] = mb_strtolower(trim($value));
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    public function campuses(): BelongsToMany
    {
        return $this->belongsToMany(Campus::class)->withPivot('is_primary')->withTimestamps();
    }

    /** Individual permission grants on top of the user's roles. */
    public function directPermissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)->withTimestamps();
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function loginOtps(): HasMany
    {
        return $this->hasMany(LoginOtp::class);
    }

    /** Staff number or email, used as the staff reference in audit entries. */
    public function staffReference(): string
    {
        return $this->staff_number ?: $this->email;
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Active roles that point at an active Role Centre. */
    public function activeRoles(): Collection
    {
        return $this->roles()
            ->where('roles.is_active', true)
            ->whereHas('roleCentre', fn (Builder $q) => $q->where('is_active', true))
            ->with(['roleCentre', 'permissions'])
            ->get();
    }

    /**
     * Authorised = active staff record with at least one active role
     * that resolves to an active Role Centre.
     */
    public function isAuthorisedForAccess(): bool
    {
        return $this->is_active && $this->activeRoles()->isNotEmpty();
    }

    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))
            ->filter()
            ->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }
}
