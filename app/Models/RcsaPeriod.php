<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Reporting-month value object derived from rcsa_submissions rows.
 * period_key / id = year * 100 + month (e.g. 202611).
 */
class RcsaPeriod
{
    public function __construct(
        public readonly int $id,
        public readonly int $year,
        public readonly int $month,
        public readonly string $label,
        public readonly Carbon $starts_on,
        public readonly Carbon $ends_on,
        public readonly ?Carbon $deadline_extended_to,
        public readonly bool $is_open,
    ) {}

    public static function key(int $year, int $month): int
    {
        return ($year * 100) + $month;
    }

    public static function fromYearMonth(
        int $year,
        int $month,
        ?Carbon $deadlineExtendedTo = null,
        ?bool $isOpen = null,
    ): self {
        $start = Carbon::create($year, $month, 1)->startOfDay();

        return new self(
            id: self::key($year, $month),
            year: $year,
            month: $month,
            label: $start->format('F Y'),
            starts_on: $start->copy(),
            ends_on: $start->copy()->endOfMonth()->startOfDay(),
            deadline_extended_to: $deadlineExtendedTo?->copy()->startOfDay(),
            is_open: $isOpen ?? true,
        );
    }

    public static function fromSubmission(RcsaSubmission $submission, ?Carbon $periodExtendedTo = null): self
    {
        return new self(
            id: (int) $submission->period_key,
            year: (int) $submission->year,
            month: (int) $submission->month,
            label: (string) $submission->label,
            starts_on: Carbon::parse($submission->starts_on)->startOfDay(),
            ends_on: Carbon::parse($submission->ends_on)->startOfDay(),
            deadline_extended_to: $periodExtendedTo
                ? $periodExtendedTo->copy()->startOfDay()
                : ($submission->deadline_extended_to
                    ? Carbon::parse($submission->deadline_extended_to)->startOfDay()
                    : null),
            is_open: (bool) $submission->is_open,
        );
    }

    /**
     * @param  Collection<int, RcsaSubmission>  $rows
     */
    public static function fromSubmissionGroup(Collection $rows): self
    {
        $first = $rows->first();
        if (! $first) {
            throw new \InvalidArgumentException('No submissions for this reporting month.');
        }

        $extended = $rows
            ->pluck('deadline_extended_to')
            ->filter()
            ->map(fn ($date) => Carbon::parse($date)->startOfDay())
            ->sort()
            ->last();

        return self::fromSubmission($first, $extended);
    }

    public function withOpen(bool $isOpen): self
    {
        return new self(
            id: $this->id,
            year: $this->year,
            month: $this->month,
            label: $this->label,
            starts_on: $this->starts_on->copy(),
            ends_on: $this->ends_on->copy(),
            deadline_extended_to: $this->deadline_extended_to?->copy(),
            is_open: $isOpen,
        );
    }

    public function withDeadlineExtendedTo(?Carbon $deadline): self
    {
        return new self(
            id: $this->id,
            year: $this->year,
            month: $this->month,
            label: $this->label,
            starts_on: $this->starts_on->copy(),
            ends_on: $this->ends_on->copy(),
            deadline_extended_to: $deadline?->copy()->startOfDay(),
            is_open: $this->is_open,
        );
    }
}
