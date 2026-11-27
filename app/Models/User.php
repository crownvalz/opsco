<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_HQ = 'hq';

    public const ROLE_DIRECTOR = 'director';

    public const ROLE_BRANCH = 'branch';

    /** @var list<string> */
    public const OVERSIGHT_ROLES = [
        self::ROLE_HQ,
        self::ROLE_DIRECTOR,
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'branch_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isHq(): bool
    {
        return $this->role === self::ROLE_HQ;
    }

    public function isDirector(): bool
    {
        return $this->role === self::ROLE_DIRECTOR;
    }

    public function isBranch(): bool
    {
        return $this->role === self::ROLE_BRANCH;
    }

    /**
     * Head Office Admin or Director of Operations — can view all branches.
     */
    public function canOverseeBranches(): bool
    {
        return in_array($this->role, self::OVERSIGHT_ROLES, true);
    }

    /**
     * Destructive / system-admin actions (reset dataset, CSV import).
     */
    public function isHeadOfficeAdmin(): bool
    {
        return $this->isHq();
    }

    public function canApproveRcsaItems(): bool
    {
        return $this->canOverseeBranches();
    }

    public function canManageDeadlines(): bool
    {
        return $this->canOverseeBranches();
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_HQ => 'Head Office Admin',
            self::ROLE_DIRECTOR => 'Director of Operations',
            self::ROLE_BRANCH => $this->branch?->name ?: 'Branch User',
            default => 'User',
        };
    }

    public function sessionKey(): string
    {
        if ($this->canOverseeBranches()) {
            return 'HQ';
        }

        return $this->branch?->name ?: 'HQ';
    }

    public function toDashboardAuth(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'roleLabel' => $this->roleLabel(),
            'isHq' => $this->isHq(),
            'isDirector' => $this->isDirector(),
            'isBranch' => $this->isBranch(),
            'canOversee' => $this->canOverseeBranches(),
            'isAdmin' => $this->isHeadOfficeAdmin(),
            'branchId' => $this->branch_id,
            'branch' => $this->branch?->name,
            'session' => $this->sessionKey(),
        ];
    }
}
