<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RcsaSubmission extends Model
{
    protected $fillable = [
        'period_key', 'year', 'month', 'label', 'starts_on', 'ends_on', 'is_open',
        'branch_id', 'status', 'submitted_at', 'submitted_by',
        'total_count', 'yes_count', 'no_count', 'na_count', 'ne_count', 'notes',
        'deadline_extended_to',
    ];

    protected $casts = [
        'period_key' => 'integer',
        'year' => 'integer',
        'month' => 'integer',
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'is_open' => 'boolean',
        'submitted_at' => 'datetime',
        'deadline_extended_to' => 'date:Y-m-d',
        'total_count' => 'integer',
        'yes_count' => 'integer',
        'no_count' => 'integer',
        'na_count' => 'integer',
        'ne_count' => 'integer',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RcsaSubmissionItem::class);
    }

    public function isSubmitted(): bool
    {
        return $this->status === 'submitted';
    }

    public function reportingPeriod(): RcsaPeriod
    {
        return RcsaPeriod::fromSubmission($this);
    }
}
