<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RcsaTemplate extends Model
{
    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_PENDING = 'pending';

    public const APPROVAL_REJECTED = 'rejected';

    protected $fillable = [
        'category_id',
        'item',
        'sort_order',
        'is_active',
        'approval_status',
        'proposed_by_user_id',
        'proposed_by_branch_id',
        'reviewed_by_user_id',
        'reviewed_at',
        'review_notes',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(RcsaAssessment::class);
    }

    public function proposedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by_user_id');
    }

    public function proposedByBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'proposed_by_branch_id');
    }

    public function reviewedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function isApproved(): bool
    {
        return $this->approval_status === self::APPROVAL_APPROVED;
    }

    public function isPending(): bool
    {
        return $this->approval_status === self::APPROVAL_PENDING;
    }

    public function isRejected(): bool
    {
        return $this->approval_status === self::APPROVAL_REJECTED;
    }

    /**
     * @param  Builder<RcsaTemplate>  $query
     * @return Builder<RcsaTemplate>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->canOverseeBranches()) {
            return $query->where(function (Builder $builder) {
                $builder->where('approval_status', self::APPROVAL_APPROVED)
                    ->orWhere('approval_status', self::APPROVAL_PENDING);
            });
        }

        return $query->where(function (Builder $builder) use ($user) {
            $builder->where('approval_status', self::APPROVAL_APPROVED)
                ->orWhere(function (Builder $pending) use ($user) {
                    $pending->where('approval_status', self::APPROVAL_PENDING)
                        ->where('proposed_by_branch_id', $user->branch_id);
                });
        });
    }
}
