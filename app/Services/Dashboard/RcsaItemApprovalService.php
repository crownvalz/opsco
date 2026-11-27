<?php

namespace App\Services\Dashboard;

use App\Models\Branch;
use App\Models\RcsaAssessment;
use App\Models\RcsaTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RcsaItemApprovalService
{
    public function __construct(
        private readonly DashboardStateService $state,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function pendingItems(): array
    {
        return RcsaTemplate::query()
            ->with(['category:id,name', 'proposedByBranch:id,name', 'proposedByUser:id,name'])
            ->where('approval_status', RcsaTemplate::APPROVAL_PENDING)
            ->orderByDesc('id')
            ->get()
            ->map(fn (RcsaTemplate $template) => [
                'templateId' => $template->id,
                'category' => $template->category?->name ?? '',
                'item' => $template->item,
                'branch' => $template->proposedByBranch?->name,
                'proposedBy' => $template->proposedByUser?->name,
                'createdAt' => $template->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    public function approve(User $reviewer, int $templateId, ?string $notes = null): array
    {
        if (! $reviewer->canApproveRcsaItems()) {
            throw new InvalidArgumentException('Only Head Office or Director of Operations can approve RCSA items.');
        }

        return DB::transaction(function () use ($reviewer, $templateId, $notes) {
            $template = RcsaTemplate::query()->findOrFail($templateId);

            if (! $template->isPending()) {
                throw new InvalidArgumentException('Only pending RCSA items can be approved.');
            }

            $template->fill([
                'approval_status' => RcsaTemplate::APPROVAL_APPROVED,
                'is_active' => true,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ])->save();

            $this->ensureAssessmentsForActiveBranches($template);

            return [
                'message' => 'RCSA item approved and rolled out to all active branches.',
                'templateId' => $template->id,
                'pending' => $this->pendingItems(),
                'state' => $this->state->state(),
            ];
        });
    }

    public function reject(User $reviewer, int $templateId, ?string $notes = null): array
    {
        if (! $reviewer->canApproveRcsaItems()) {
            throw new InvalidArgumentException('Only Head Office or Director of Operations can reject RCSA items.');
        }

        return DB::transaction(function () use ($reviewer, $templateId, $notes) {
            $template = RcsaTemplate::query()->findOrFail($templateId);

            if (! $template->isPending()) {
                throw new InvalidArgumentException('Only pending RCSA items can be rejected.');
            }

            $template->fill([
                'approval_status' => RcsaTemplate::APPROVAL_REJECTED,
                'is_active' => false,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ])->save();

            RcsaAssessment::query()
                ->where('rcsa_template_id', $template->id)
                ->delete();

            return [
                'message' => 'RCSA item proposal rejected.',
                'templateId' => $template->id,
                'pending' => $this->pendingItems(),
                'state' => $this->state->state(),
            ];
        });
    }

    private function ensureAssessmentsForActiveBranches(RcsaTemplate $template): void
    {
        $branchIds = Branch::query()
            ->where('is_active', true)
            ->pluck('id');

        foreach ($branchIds as $branchId) {
            RcsaAssessment::query()->firstOrCreate(
                [
                    'branch_id' => $branchId,
                    'rcsa_template_id' => $template->id,
                ],
                [
                    'status' => 'N/E',
                    'remarks' => null,
                    'action_plan' => null,
                    'target_date' => null,
                ],
            );
        }
    }
}
