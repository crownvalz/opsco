<?php

namespace App\Services\Dashboard;

use App\Models\Branch;
use App\Models\RcsaAssessment;
use App\Models\RcsaPeriod;
use App\Models\RcsaSubmission;
use App\Models\RcsaSubmissionItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RcsaMonthlyReportService
{
    /**
     * RCSA monthly calendar (example: November report):
     * - Prepare / edit opens: 10 Nov
     * - Submit window: 1 Dec – 10 Dec
     * - Closes after 10 Dec (unless HQ extends)
     */
    public const PREPARE_DAY = 10;

    public const SUBMIT_OPEN_DAY = 1;

    public const DEADLINE_DAY = 10;

    public function ensureCurrentPeriod(): RcsaPeriod
    {
        return $this->ensureActivePeriod();
    }

    public function ensureActivePeriod(?Carbon $now = null): RcsaPeriod
    {
        $target = $this->activePeriodDate($now);

        return $this->ensurePeriod($target->year, $target->month);
    }

    public function ensurePeriod(int $year, int $month): RcsaPeriod
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $periodKey = RcsaPeriod::key($year, $month);
        $label = $start->format('F Y');
        $startsOn = $start->toDateString();
        $endsOn = $start->copy()->endOfMonth()->toDateString();
        $period = RcsaPeriod::fromYearMonth($year, $month);
        $shouldBeOpen = $this->isPeriodOpen($period);

        $this->syncBranchPlaceholders($period, [
            'period_key' => $periodKey,
            'year' => $year,
            'month' => $month,
            'label' => $label,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'is_open' => $shouldBeOpen,
        ]);

        RcsaSubmission::query()
            ->where('period_key', $periodKey)
            ->update([
                'label' => $label,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'is_open' => $shouldBeOpen,
            ]);

        return $this->findPeriodOrFail($periodKey);
    }

    public function periods(?Carbon $now = null): Collection
    {
        $now = ($now ?: Carbon::now())->startOfDay();
        $this->ensureActivePeriod($now);
        $this->ensureNearbyPeriods($now);

        return RcsaSubmission::query()
            ->select('period_key', 'year', 'month', 'label', 'starts_on', 'ends_on', 'is_open')
            ->selectRaw('MAX(deadline_extended_to) as deadline_extended_to')
            ->groupBy('period_key', 'year', 'month', 'label', 'starts_on', 'ends_on', 'is_open')
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get()
            ->map(function ($row) use ($now) {
                $period = new RcsaPeriod(
                    id: (int) $row->period_key,
                    year: (int) $row->year,
                    month: (int) $row->month,
                    label: (string) $row->label,
                    starts_on: Carbon::parse($row->starts_on)->startOfDay(),
                    ends_on: Carbon::parse($row->ends_on)->startOfDay(),
                    deadline_extended_to: $row->deadline_extended_to
                        ? Carbon::parse($row->deadline_extended_to)->startOfDay()
                        : null,
                    is_open: (bool) $row->is_open,
                );

                return $this->periodSummary($period, null, $now);
            })
            // Hide future months until prepare opens (e.g. no December before 10 Dec).
            ->filter(fn (array $summary) => ($summary['phase'] ?? '') !== 'upcoming')
            ->values();
    }

    public function periodDetail(int $periodId): array
    {
        $period = $this->findPeriodOrFail($periodId);
        $this->syncBranchPlaceholders($period);
        $branches = $this->branchRows($period);

        return [
            'period' => $this->periodSummary($period, $branches),
            'branches' => $branches,
            'missing' => $branches->where('status', 'pending')->values(),
            'submitted' => $branches->where('status', 'submitted')->values(),
            'unlocked' => $branches->where('status', 'unlocked')->values(),
        ];
    }

    public function checklist(int $periodId, ?string $branchName = null): array
    {
        $period = $this->findPeriodOrFail($periodId);
        $this->syncBranchPlaceholders($period);
        $summary = $this->periodSummary($period);
        $branches = $this->branchRows($period);
        $branchRow = null;

        if ($branchName && $branchName !== 'HQ' && $branchName !== 'ALL') {
            $branchRow = $branches->firstWhere('branch', $branchName);
        }

        $periodOpen = $branchRow
            ? $this->isOpenForBranch($period, $branchRow['branch'])
            : $this->isPeriodOpen($period);

        $branchStatus = $branchRow['status'] ?? 'pending';
        $canEdit = $periodOpen && in_array($branchStatus, ['pending', 'unlocked'], true);
        $useLive = $periodOpen && in_array($branchStatus, ['pending', 'unlocked'], true);

        if ($useLive || ($periodOpen && ! $branchRow)) {
            $items = $this->liveItems($branchName);
            $source = 'live';
        } else {
            $items = $this->snapshotItems($period, $branchName);
            $source = 'snapshot';
        }

        if (! $branchName || $branchName === 'HQ' || $branchName === 'ALL') {
            $canEdit = false;
            $items = $periodOpen ? $this->liveItems(null) : $this->snapshotItems($period, null);
            $source = $periodOpen ? 'live' : 'snapshot';
            $branchStatus = 'overview';
            $periodOpen = $this->isPeriodOpen($period);
        }

        $deadline = $branchRow
            ? Carbon::parse($branchRow['deadline'])
            : $this->effectiveDeadline($period);
        $now = Carbon::now()->startOfDay();
        $phase = $summary['phase'];
        $canSubmit = $periodOpen
            && in_array($branchStatus, ['pending', 'unlocked'], true)
            && $this->canSubmitPeriod($period, $now, $branchRow
                ? RcsaSubmission::query()
                    ->where('period_key', $period->id)
                    ->whereHas('branch', fn ($q) => $q->where('name', $branchRow['branch']))
                    ->first()
                : null);

        return [
            'period' => $summary,
            'editable' => $canEdit,
            'periodOpen' => $periodOpen,
            'canSubmit' => $canSubmit,
            'phase' => $phase,
            'phaseLabel' => $summary['phaseLabel'],
            'source' => $source,
            'prepareOpensOn' => $summary['prepareOpensOn'],
            'prepareOpensLabel' => $summary['prepareOpensLabel'],
            'submitOpensOn' => $summary['submitOpensOn'],
            'submitOpensLabel' => $summary['submitOpensLabel'],
            'deadline' => $deadline->format('Y-m-d'),
            'deadlineLabel' => $deadline->format('j M Y'),
            'daysRemaining' => (int) $now->diffInDays($deadline, false),
            'isActive' => $summary['isActive'],
            'branch' => $branchRow['branch'] ?? ($branchName && ! in_array($branchName, ['HQ', 'ALL'], true) ? $branchName : null),
            'branchStatus' => $branchStatus,
            'branches' => $branches->values(),
            'workspaceUrl' => ($branchRow && $periodOpen && in_array($branchStatus, ['pending', 'unlocked'], true))
                ? url('/rcsa/workspace/'.$period->id.'?branch='.urlencode($branchRow['branch']))
                : null,
            'items' => $items,
            'canUnlock' => $periodOpen
                && $branchStatus === 'submitted'
                && ($summary['isActive'] || false),
            'canHqUnlockPast' => $periodOpen && $branchStatus === 'submitted' && ! ($summary['isActive'] ?? false),
            'message' => $this->checklistMessage(
                $phase,
                $branchStatus,
                $branchRow['extended'] ?? false,
                $summary['isActive'] ?? false,
                $summary
            ),
            'roleHints' => [
                'hq' => 'Monitor submissions, unlock access, and extend deadlines.',
                'branch' => 'Prepare in Workspace from the 10th. Submit between the 1st and 10th of the next month.',
            ],
        ];
    }

    public function unlockBranch(int $periodId, string $branchName): array
    {
        $period = $this->assertPeriodOpenForBranch($periodId, $branchName);
        $branch = Branch::query()->where('name', $branchName)->where('is_active', true)->firstOrFail();

        $submission = RcsaSubmission::query()
            ->where('period_key', $period->id)
            ->where('branch_id', $branch->id)
            ->firstOrFail();

        if ($submission->status !== 'submitted') {
            throw new InvalidArgumentException('Only a submitted report can be unlocked.');
        }

        $submission->status = 'unlocked';
        $submission->save();

        return [
            'submission' => $this->mapSubmission($submission->fresh(['branch'])),
            'period' => $this->periodDetail($period->id),
            'workspaceUrl' => url('/rcsa/workspace/'.$period->id.'?branch='.urlencode($branch->name)),
        ];
    }

    public function extendDeadline(int $periodId, int $days, ?string $branchName = null): array
    {
        if ($days < 1 || $days > 90) {
            throw new InvalidArgumentException('Extend by 1–90 days.');
        }

        $period = $this->findPeriodOrFail($periodId);
        $this->syncBranchPlaceholders($period);
        $now = Carbon::now()->startOfDay();

        if ($branchName && $branchName !== 'HQ' && $branchName !== 'ALL') {
            $branch = Branch::query()->where('name', $branchName)->where('is_active', true)->firstOrFail();
            $submission = RcsaSubmission::query()
                ->where('period_key', $period->id)
                ->where('branch_id', $branch->id)
                ->firstOrFail();

            $current = $this->effectiveDeadline($period, $submission);
            $from = $current->greaterThan($now) ? $current : $now;
            $submission->deadline_extended_to = $from->copy()->addDays($days)->toDateString();
            $submission->is_open = true;
            $submission->save();

            return [
                'scope' => 'branch',
                'branch' => $branch->name,
                'days' => $days,
                'deadline' => $submission->deadline_extended_to,
                'deadlineLabel' => Carbon::parse($submission->deadline_extended_to)->format('j M Y'),
                'period' => $this->periodDetail($period->id),
            ];
        }

        $current = $this->effectiveDeadline($period);
        $from = $current->greaterThan($now) ? $current : $now;
        $extendedTo = $from->copy()->addDays($days)->toDateString();

        RcsaSubmission::query()
            ->where('period_key', $period->id)
            ->update([
                'deadline_extended_to' => $extendedTo,
                'is_open' => true,
            ]);

        return [
            'scope' => 'all',
            'branch' => null,
            'days' => $days,
            'deadline' => $extendedTo,
            'deadlineLabel' => Carbon::parse($extendedTo)->format('j M Y'),
            'period' => $this->periodDetail($period->id),
        ];
    }

    public function branchHistory(string $branchName): array
    {
        $branch = Branch::query()->where('name', $branchName)->where('is_active', true)->firstOrFail();
        $this->ensureNearbyPeriods();

        $rows = RcsaSubmission::query()
            ->where('branch_id', $branch->id)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get()
            ->map(function (RcsaSubmission $row) use ($branch) {
                $period = $row->reportingPeriod();
                $open = $this->isOpenForBranch($period, $branch->name);
                $isActive = $this->isActiveReportingMonth($period);

                return [
                    'id' => $row->id,
                    'periodId' => $row->period_key,
                    'period' => $row->label,
                    'year' => $row->year,
                    'month' => $row->month,
                    'status' => $row->status,
                    'submittedAt' => $row->submitted_at?->format('Y-m-d H:i'),
                    'deadline' => $this->effectiveDeadline($period, $row)->format('Y-m-d'),
                    'deadlineLabel' => $this->effectiveDeadline($period, $row)->format('j M Y'),
                    'open' => $open,
                    'isActive' => $isActive,
                    'canUnlock' => $open && $isActive && $row->status === 'submitted',
                    'total' => $row->total_count,
                    'yes' => $row->yes_count,
                    'no' => $row->no_count,
                    'rate' => $row->total_count > 0
                        ? (int) round(($row->yes_count / $row->total_count) * 100)
                        : 0,
                    'workspaceUrl' => $open
                        ? url('/rcsa/workspace/'.$row->period_key.'?branch='.urlencode($branch->name))
                        : null,
                ];
            })
            ->values();

        return [
            'branch' => $branch->name,
            'history' => $rows,
        ];
    }

    public function assertPeriodOpenForBranch(int $periodId, string $branchName): RcsaPeriod
    {
        $period = $this->findPeriodOrFail($periodId);
        if (! $this->isOpenForBranch($period, $branchName)) {
            throw new InvalidArgumentException('This RCSA month is closed for this branch. Ask Head Office to extend the deadline.');
        }

        return $period;
    }

    public function assertActiveEditable(?string $branchName = null): RcsaPeriod
    {
        if ($branchName && $branchName !== 'HQ') {
            return $this->openEditablePeriodForBranch($branchName);
        }

        $period = $this->ensureActivePeriod();
        if (! $this->isPeriodOpen($period)) {
            throw new InvalidArgumentException('RCSA editing is closed for now.');
        }

        return $period;
    }

    public function openEditablePeriodForBranch(string $branchName): RcsaPeriod
    {
        $this->ensureNearbyPeriods();
        $branch = Branch::query()->where('name', $branchName)->where('is_active', true)->firstOrFail();

        $submissions = RcsaSubmission::query()
            ->where('branch_id', $branch->id)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get();

        foreach ($submissions as $submission) {
            $period = $submission->reportingPeriod();
            if (! $this->isOpenForBranch($period, $branchName)) {
                continue;
            }

            if (in_array($submission->status, ['pending', 'unlocked'], true)) {
                return $period;
            }
        }

        throw new InvalidArgumentException('RCSA editing is closed for this branch. Ask Head Office to unlock or extend the deadline.');
    }

    public function assertCanEditBranch(?string $branchName = null, ?int $assessmentId = null): void
    {
        if (! $branchName && $assessmentId) {
            $assessment = RcsaAssessment::with('branch:id,name')->findOrFail($assessmentId);
            $branchName = $assessment->branch?->name;
        }

        if (! $branchName) {
            throw new InvalidArgumentException('Select a branch before editing RCSA.');
        }

        $this->openEditablePeriodForBranch($branchName);
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function checklistMessage(
        string $phase,
        string $branchStatus,
        bool $extended = false,
        bool $isActive = false,
        array $summary = [],
    ): string {
        $suffix = $extended ? ' (deadline extended)' : '';
        $prepareLabel = $summary['prepareOpensLabel'] ?? 'the 10th';
        $submitLabel = ($summary['submitOpensLabel'] ?? '1st').' – '.($summary['deadlineLabel'] ?? '10th');

        if ($phase === 'upcoming') {
            return "Not open yet — prepare starts {$prepareLabel}. Submit window {$submitLabel}.";
        }

        if ($phase === 'closed') {
            return 'Closed — past the 10th deadline. Ask Head Office to unlock or extend if needed.';
        }

        return match ($branchStatus) {
            'submitted' => $isActive
                ? 'Submitted — unlock to revise in Workspace, then submit again before '.$summary['deadlineLabel'].$suffix
                : 'Submitted — only Head Office can unlock past months.'.$suffix,
            'unlocked' => 'Unlocked — revise in Workspace, then submit again before '.$summary['deadlineLabel'].$suffix,
            'overview' => 'Head Office view — pick a branch to monitor, unlock, or open Workspace.',
            default => match ($phase) {
                'prepare' => "Prepare phase — edit in Workspace from {$prepareLabel}. Submit opens {$summary['submitOpensLabel']}.{$suffix}",
                'submit' => "Submit window open ({$submitLabel}) — finish in Workspace and submit.{$suffix}",
                default => 'Open Workspace to prepare the monthly RCSA report.'.$suffix,
            },
        };
    }

    public function submitBranch(int $periodId, string $branchName, ?string $submittedBy = null, ?string $notes = null): array
    {
        $period = $this->assertPeriodOpenForBranch($periodId, $branchName);
        $branch = Branch::query()->where('name', $branchName)->where('is_active', true)->firstOrFail();
        $submission = RcsaSubmission::query()
            ->where('period_key', $period->id)
            ->where('branch_id', $branch->id)
            ->first();

        if (! $this->canSubmitPeriod($period, null, $submission)) {
            $opens = $this->submitOpensOn($period->year, $period->month)->format('j M Y');
            $closes = $this->deadlineFor($period->year, $period->month)->format('j M Y');
            throw new InvalidArgumentException(
                "Submit is only allowed from {$opens} to {$closes}. Keep preparing in Workspace until then."
            );
        }


        return DB::transaction(function () use ($period, $branch, $submittedBy, $notes) {
            $submission = RcsaSubmission::firstOrCreate(
                [
                    'period_key' => $period->id,
                    'branch_id' => $branch->id,
                ],
                [
                    'year' => $period->year,
                    'month' => $period->month,
                    'label' => $period->label,
                    'starts_on' => $period->starts_on->toDateString(),
                    'ends_on' => $period->ends_on->toDateString(),
                    'is_open' => true,
                    'status' => 'pending',
                ]
            );

            $assessments = RcsaAssessment::with(['template.category'])
                ->where('branch_id', $branch->id)
                ->orderBy('id')
                ->get();

            if ($assessments->isEmpty()) {
                throw new InvalidArgumentException('No RCSA items found for this branch.');
            }

            RcsaSubmissionItem::query()->where('rcsa_submission_id', $submission->id)->delete();

            $rows = [];
            foreach ($assessments as $index => $assessment) {
                $rows[] = [
                    'rcsa_submission_id' => $submission->id,
                    'category' => $assessment->template?->category?->name,
                    'item' => $assessment->template?->item ?? '',
                    'status' => $assessment->status,
                    'remarks' => $assessment->remarks,
                    'action_plan' => $assessment->action_plan,
                    'target_date' => $assessment->target_date?->format('Y-m-d'),
                    'sort_order' => $index + 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            RcsaSubmissionItem::query()->insert($rows);

            $counts = [
                'total_count' => $assessments->count(),
                'yes_count' => $assessments->where('status', 'YES')->count(),
                'no_count' => $assessments->where('status', 'NO')->count(),
                'na_count' => $assessments->where('status', 'N/A')->count(),
                'ne_count' => $assessments->where('status', 'N/E')->count(),
            ];

            $submission->fill([
                ...$counts,
                'status' => 'submitted',
                'submitted_at' => now(),
                'submitted_by' => $submittedBy ?: 'Branch User',
                'notes' => $notes,
            ])->save();

            return $this->mapSubmission($submission->fresh(['branch', 'items']));
        });
    }

    public function submissionDetail(int $submissionId): array
    {
        $submission = RcsaSubmission::with(['branch', 'items' => fn ($q) => $q->orderBy('sort_order')])
            ->findOrFail($submissionId);

        $detail = $this->mapSubmission($submission, true);
        $period = $submission->reportingPeriod();
        $open = $this->isPeriodOpen($period, null, $submission);
        $phase = $this->phaseFor($period, null, $submission);
        $canEdit = $open && in_array($submission->status, ['pending', 'unlocked'], true);
        $branchName = $submission->branch?->name;

        $detail['phase'] = $phase;
        $detail['phaseLabel'] = $this->phaseLabel($phase);
        $detail['periodOpen'] = $open;
        $detail['canEdit'] = $canEdit;
        $detail['workspaceUrl'] = ($canEdit && $branchName)
            ? url('/rcsa/workspace/'.$submission->period_key.'?branch='.urlencode($branchName))
            : null;
        $detail['viewUrl'] = url('/rcsa/reports/submissions/'.$submission->id.'/view');
        $detail['exportCsvUrl'] = url('/rcsa/reports/submissions/'.$submission->id.'/export/csv');
        $detail['exportExcelUrl'] = url('/rcsa/reports/submissions/'.$submission->id.'/export/excel');
        $detail['importTemplateUrl'] = url('/rcsa/reports/submissions/'.$submission->id.'/import/template');
        $detail['importUrl'] = url('/rcsa/reports/submissions/'.$submission->id.'/import');
        $detail['deadlineLabel'] = $this->effectiveDeadline($period, $submission)->format('j M Y');
        $detail['windowText'] = sprintf(
            'Prepare from %s · Submit %s – %s',
            $this->prepareOpensOn($period->year, $period->month)->format('j M'),
            $this->submitOpensOn($period->year, $period->month)->format('j M'),
            $this->effectiveDeadline($period, $submission)->format('j M Y')
        );

        return $detail;
    }

    public function openOrCreatePeriod(?int $year = null, ?int $month = null): array
    {
        if ($year && $month) {
            $period = $this->ensurePeriod($year, $month);
        } else {
            $period = $this->ensureActivePeriod();
        }

        return $this->periodDetail($period->id);
    }

    public function isPeriodEditable(RcsaPeriod $period, ?Carbon $now = null): bool
    {
        return $this->isPeriodOpen($period, $now);
    }

    public function isActiveReportingMonth(RcsaPeriod $period, ?Carbon $now = null): bool
    {
        $now = ($now ?: Carbon::now())->startOfDay();
        $active = $this->activePeriodDate($now);

        return (int) $period->year === (int) $active->year
            && (int) $period->month === (int) $active->month;
    }

    public function prepareOpensOn(int $year, int $month): Carbon
    {
        return Carbon::create($year, $month, self::PREPARE_DAY)->startOfDay();
    }

    public function submitOpensOn(int $year, int $month): Carbon
    {
        return Carbon::create($year, $month, 1)
            ->addMonthNoOverflow()
            ->day(self::SUBMIT_OPEN_DAY)
            ->startOfDay();
    }

    public function deadlineFor(int $year, int $month): Carbon
    {
        return Carbon::create($year, $month, 1)
            ->addMonthNoOverflow()
            ->day(self::DEADLINE_DAY)
            ->startOfDay();
    }

    public function effectiveDeadline(RcsaPeriod $period, ?RcsaSubmission $submission = null): Carbon
    {
        $deadline = $this->deadlineFor($period->year, $period->month);

        if ($period->deadline_extended_to) {
            $extended = $period->deadline_extended_to->copy()->startOfDay();
            if ($extended->greaterThan($deadline)) {
                $deadline = $extended;
            }
        }

        if ($submission?->deadline_extended_to) {
            $branchExtended = Carbon::parse($submission->deadline_extended_to)->startOfDay();
            if ($branchExtended->greaterThan($deadline)) {
                $deadline = $branchExtended;
            }
        }

        return $deadline;
    }

    public function phaseFor(RcsaPeriod $period, ?Carbon $now = null, ?RcsaSubmission $submission = null): string
    {
        $now = ($now ?: Carbon::now())->startOfDay();
        $prepareOpens = $this->prepareOpensOn($period->year, $period->month);
        $submitOpens = $this->submitOpensOn($period->year, $period->month);
        $deadline = $this->effectiveDeadline($period, $submission);

        if ($now->lt($prepareOpens)) {
            return 'upcoming';
        }

        if ($now->gt($deadline)) {
            return 'closed';
        }

        if ($now->lt($submitOpens)) {
            return 'prepare';
        }

        return 'submit';
    }

    public function phaseLabel(string $phase): string
    {
        return match ($phase) {
            'upcoming' => 'Not open yet',
            'prepare' => 'Prepare',
            'submit' => 'Submit window',
            'closed' => 'Closed',
            default => 'Unknown',
        };
    }

    public function isPeriodOpen(RcsaPeriod $period, ?Carbon $now = null, ?RcsaSubmission $submission = null): bool
    {
        $now = ($now ?: Carbon::now())->startOfDay();
        $prepareOpens = $this->prepareOpensOn($period->year, $period->month);
        $deadline = $this->effectiveDeadline($period, $submission);

        return $now->gte($prepareOpens) && $now->lte($deadline);
    }

    public function canSubmitPeriod(RcsaPeriod $period, ?Carbon $now = null, ?RcsaSubmission $submission = null): bool
    {
        $now = ($now ?: Carbon::now())->startOfDay();
        $submitOpens = $this->submitOpensOn($period->year, $period->month);
        $deadline = $this->effectiveDeadline($period, $submission);

        return $now->gte($submitOpens) && $now->lte($deadline);
    }

    public function isOpenForBranch(RcsaPeriod $period, string $branchName, ?Carbon $now = null): bool
    {
        $now = ($now ?: Carbon::now())->startOfDay();
        $branch = Branch::query()->where('name', $branchName)->first();
        if (! $branch) {
            return false;
        }

        $submission = RcsaSubmission::query()
            ->where('period_key', $period->id)
            ->where('branch_id', $branch->id)
            ->first();

        return $this->isPeriodOpen($period, $now, $submission);
    }

    public function findPeriodOrFail(int $periodKey): RcsaPeriod
    {
        $rows = RcsaSubmission::query()
            ->where('period_key', $periodKey)
            ->get();

        if ($rows->isEmpty()) {
            $year = intdiv($periodKey, 100);
            $month = $periodKey % 100;
            if ($year < 2020 || $month < 1 || $month > 12) {
                throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)
                    ->setModel(RcsaSubmission::class, [$periodKey]);
            }

            return $this->ensurePeriod($year, $month);
        }

        return RcsaPeriod::fromSubmissionGroup($rows);
    }

    /**
     * Focus month for dashboards:
     * - Days 1–10: previous month (submit window)
     * - Days 11–end: current month (prepare phase)
     * Example: 5 Dec → November; 15 Nov → November; 10 Nov → October (deadline day).
     */
    private function activePeriodDate(?Carbon $now = null): Carbon
    {
        $now = ($now ?: Carbon::now())->startOfDay();

        if ($now->day <= self::DEADLINE_DAY) {
            return $now->copy()->subMonthNoOverflow()->startOfMonth();
        }

        return $now->copy()->startOfMonth();
    }

    private function ensureNearbyPeriods(?Carbon $now = null): void
    {
        $now = ($now ?: Carbon::now())->startOfDay();
        $active = $this->activePeriodDate($now);
        $this->ensurePeriod($active->year, $active->month);

        $prev = $active->copy()->subMonthNoOverflow();
        $this->ensurePeriod($prev->year, $prev->month);

        // Do not create next month until its prepare day (10th) arrives.
        $next = $active->copy()->addMonthNoOverflow();
        if ($now->gte($this->prepareOpensOn($next->year, $next->month))) {
            $this->ensurePeriod($next->year, $next->month);
        }
    }

    private function liveItems(?string $branchName = null): array
    {
        $query = RcsaAssessment::with(['branch:id,name', 'template.category:id,name', 'template:id,category_id,item'])
            ->orderBy('id');

        if ($branchName && $branchName !== 'HQ' && $branchName !== 'ALL') {
            $query->whereHas('branch', fn ($q) => $q->where('name', $branchName));
        }

        return $query->get()->map(fn (RcsaAssessment $row) => [
            'id' => $row->id,
            'branch' => $row->branch?->name,
            'category' => $row->template?->category?->name ?? '',
            'item' => $row->template?->item ?? '',
            'status' => $row->status,
            'remarks' => $row->remarks ?? '',
            'actionPlan' => $row->action_plan ?? '',
            'targetDate' => $row->target_date?->format('Y-m-d') ?? '',
        ])->values()->all();
    }

    private function snapshotItems(RcsaPeriod $period, ?string $branchName = null): array
    {
        $query = RcsaSubmission::with(['branch:id,name', 'items' => fn ($q) => $q->orderBy('sort_order')])
            ->where('period_key', $period->id)
            ->where('status', 'submitted');

        if ($branchName && $branchName !== 'HQ' && $branchName !== 'ALL') {
            $query->whereHas('branch', fn ($q) => $q->where('name', $branchName));
        }

        $items = [];
        foreach ($query->get() as $submission) {
            foreach ($submission->items as $item) {
                $items[] = [
                    'id' => $item->id,
                    'branch' => $submission->branch?->name,
                    'category' => $item->category ?? '',
                    'item' => $item->item,
                    'status' => $item->status,
                    'remarks' => $item->remarks ?? '',
                    'actionPlan' => $item->action_plan ?? '',
                    'targetDate' => $item->target_date?->format('Y-m-d') ?? '',
                    'submissionId' => $submission->id,
                ];
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>|null  $defaults
     */
    private function syncBranchPlaceholders(RcsaPeriod $period, ?array $defaults = null): void
    {
        $branchIds = Branch::query()->where('is_active', true)->pluck('id');
        $defaults ??= [
            'period_key' => $period->id,
            'year' => $period->year,
            'month' => $period->month,
            'label' => $period->label,
            'starts_on' => $period->starts_on->toDateString(),
            'ends_on' => $period->ends_on->toDateString(),
            'is_open' => $period->is_open,
        ];

        foreach ($branchIds as $branchId) {
            RcsaSubmission::firstOrCreate(
                [
                    'period_key' => $period->id,
                    'branch_id' => $branchId,
                ],
                [
                    ...$defaults,
                    'status' => 'pending',
                ]
            );
        }
    }

    private function periodSummary(RcsaPeriod $period, ?Collection $branches = null, ?Carbon $now = null): array
    {
        $now = ($now ?: Carbon::now())->startOfDay();
        $branches ??= $this->branchRows($period);
        $submitted = $branches->where('status', 'submitted')->count();
        $pending = $branches->where('status', 'pending')->count();
        $unlocked = $branches->where('status', 'unlocked')->count();
        $deadline = $this->effectiveDeadline($period);
        $baseDeadline = $this->deadlineFor($period->year, $period->month);
        $prepareOpens = $this->prepareOpensOn($period->year, $period->month);
        $submitOpens = $this->submitOpensOn($period->year, $period->month);
        $phase = $this->phaseFor($period, $now);
        $isActive = $this->isActiveReportingMonth($period, $now);
        $isOpen = $this->isPeriodOpen($period, $now);
        $canSubmit = $this->canSubmitPeriod($period, $now);
        $daysRemaining = $now->diffInDays($deadline, false);

        return [
            'id' => $period->id,
            'year' => $period->year,
            'month' => $period->month,
            'label' => $period->label,
            'startsOn' => $period->starts_on->format('Y-m-d'),
            'endsOn' => $period->ends_on->format('Y-m-d'),
            'prepareOpensOn' => $prepareOpens->format('Y-m-d'),
            'prepareOpensLabel' => $prepareOpens->format('j M Y'),
            'submitOpensOn' => $submitOpens->format('Y-m-d'),
            'submitOpensLabel' => $submitOpens->format('j M Y'),
            'deadline' => $deadline->format('Y-m-d'),
            'deadlineLabel' => $deadline->format('j M Y'),
            'baseDeadline' => $baseDeadline->format('Y-m-d'),
            'baseDeadlineLabel' => $baseDeadline->format('j M Y'),
            'extended' => $deadline->greaterThan($baseDeadline),
            'daysRemaining' => (int) $daysRemaining,
            'phase' => $phase,
            'phaseLabel' => $this->phaseLabel($phase),
            'canSubmit' => $canSubmit,
            'isOpen' => $isOpen,
            'isActive' => $isActive,
            'editable' => $isOpen,
            'windowText' => sprintf(
                'Prepare from %s · Submit %s – %s',
                $prepareOpens->format('j M'),
                $submitOpens->format('j M'),
                $deadline->format('j M Y')
            ),
            'totalBranches' => $branches->count(),
            'submittedCount' => $submitted,
            'pendingCount' => $pending,
            'unlockedCount' => $unlocked,
            'completionRate' => $branches->count() > 0
                ? (int) round(($submitted / $branches->count()) * 100)
                : 0,
        ];
    }

    private function branchRows(RcsaPeriod $period): Collection
    {
        $baseDeadline = $this->deadlineFor($period->year, $period->month);

        return RcsaSubmission::with('branch:id,name')
            ->where('period_key', $period->id)
            ->get()
            ->sortBy(fn (RcsaSubmission $row) => $row->branch?->name)
            ->values()
            ->map(function (RcsaSubmission $row) use ($period, $baseDeadline) {
                $deadline = $this->effectiveDeadline($period, $row);
                $open = $this->isPeriodOpen($period, null, $row);
                $phase = $this->phaseFor($period, null, $row);
                $late = $row->status === 'submitted'
                    && $row->submitted_at
                    && $row->submitted_at->gt($baseDeadline->copy()->endOfDay());

                return [
                    'id' => $row->id,
                    'branch' => $row->branch?->name,
                    'status' => $row->status,
                    'submittedAt' => $row->submitted_at?->format('Y-m-d H:i'),
                    'submittedBy' => $row->submitted_by,
                    'late' => $late,
                    'open' => $open,
                    'phase' => $phase,
                    'canSubmit' => $this->canSubmitPeriod($period, null, $row),
                    'deadline' => $deadline->format('Y-m-d'),
                    'deadlineLabel' => $deadline->format('j M Y'),
                    'extended' => $deadline->greaterThan($baseDeadline),
                    'total' => $row->total_count,
                    'yes' => $row->yes_count,
                    'no' => $row->no_count,
                    'na' => $row->na_count,
                    'ne' => $row->ne_count,
                    'rate' => $row->total_count > 0
                        ? (int) round(($row->yes_count / $row->total_count) * 100)
                        : 0,
                ];
            });
    }

    private function mapSubmission(RcsaSubmission $submission, bool $withItems = false): array
    {
        $payload = [
            'id' => $submission->id,
            'periodId' => $submission->period_key,
            'period' => $submission->label,
            'branch' => $submission->branch?->name,
            'status' => $submission->status,
            'submittedAt' => $submission->submitted_at?->format('Y-m-d H:i'),
            'submittedBy' => $submission->submitted_by,
            'notes' => $submission->notes,
            'total' => $submission->total_count,
            'yes' => $submission->yes_count,
            'no' => $submission->no_count,
            'na' => $submission->na_count,
            'ne' => $submission->ne_count,
            'rate' => $submission->total_count > 0
                ? (int) round(($submission->yes_count / $submission->total_count) * 100)
                : 0,
        ];

        if ($withItems) {
            $payload['items'] = $submission->items->map(fn (RcsaSubmissionItem $item) => [
                'id' => $item->id,
                'category' => $item->category,
                'item' => $item->item,
                'status' => $item->status,
                'remarks' => $item->remarks,
                'actionPlan' => $item->action_plan,
                'targetDate' => $item->target_date?->format('Y-m-d'),
            ])->values();
        }

        return $payload;
    }
}
