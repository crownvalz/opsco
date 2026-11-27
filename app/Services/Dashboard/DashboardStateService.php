<?php

namespace App\Services\Dashboard;

use App\Models\Licence;
use App\Models\MaintenanceIssue;
use App\Models\RcsaAssessment;
use App\Models\RcsaTemplate;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DashboardStateService
{
    public function __construct(
        private readonly DashboardLookupService $lookup,
        private readonly DashboardOptionsService $options,
    ) {}

    public function payload(): array
    {
        return [
            'state' => $this->state(),
            'options' => $this->options->all(),
            'rcsaPendingApprovals' => $this->pendingApprovalsForPayload(),
        ];
    }

    public function state(): array
    {
        return [
            'maintenance' => $this->maintenanceRows(),
            'licences' => $this->licenceRows(),
            'rcsa' => $this->rcsaRows(),
        ];
    }

    public function persist(array $state): void
    {
        DB::transaction(function () use ($state) {
            $this->syncMaintenance($state['maintenance'] ?? []);
            $this->syncLicences($state['licences'] ?? []);
            $this->syncRcsa($state['rcsa'] ?? []);
        });
    }

    private function maintenanceRows()
    {
        return MaintenanceIssue::with(['branch:id,name', 'category:id,name', 'officer:id,name'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (MaintenanceIssue $row) => [
                'id' => $row->id,
                'branch' => $row->branch?->name,
                'category' => $row->category?->name ?? '',
                'title' => $row->title,
                'priority' => $row->priority,
                'officer' => $row->officer?->name ?? '',
                'targetDate' => $row->target_date?->format('Y-m-d') ?? '',
                'status' => $row->status,
            ])
            ->values();
    }

    private function licenceRows()
    {
        return Licence::with(['branch:id,name', 'category:id,name'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Licence $row) => [
                'id' => $row->id,
                'branch' => $row->branch?->name,
                'category' => $row->category?->name ?? '',
                'title' => $row->title,
                'authority' => $row->authority ?? '',
                'expiryDate' => $row->expiry_date?->format('Y-m-d') ?? '',
                'status' => $row->status,
            ])
            ->values();
    }

    private function rcsaRows()
    {
        $user = $this->currentUser();

        $query = RcsaAssessment::with([
            'branch:id,name',
            'template.category:id,name',
            'template:id,category_id,item,approval_status,is_active,proposed_by_branch_id',
        ])
            ->whereHas('template', function ($builder) use ($user) {
                if ($user instanceof User) {
                    $builder->visibleTo($user);
                } else {
                    $builder->where('approval_status', RcsaTemplate::APPROVAL_APPROVED);
                }
            })
            ->orderBy('id');

        return $query->get()
            ->map(function (RcsaAssessment $row) use ($user) {
                $approvalStatus = $row->template?->approval_status ?? RcsaTemplate::APPROVAL_APPROVED;
                $isHq = $user?->isHq() ?? false;

                return [
                    'id' => $row->id,
                    'branch' => $row->branch?->name,
                    'category' => $row->template?->category?->name ?? '',
                    'item' => $row->template?->item ?? '',
                    'status' => $row->status,
                    'remarks' => $row->remarks ?? '',
                    'actionPlan' => $row->action_plan ?? '',
                    'targetDate' => $row->target_date?->format('Y-m-d') ?? '',
                    'approvalStatus' => $approvalStatus,
                    'templateId' => $row->rcsa_template_id,
                    'canEditStructure' => $isHq,
                    'canDelete' => $isHq,
                ];
            })
            ->values();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pendingApprovalsForPayload(): array
    {
        $user = $this->currentUser();
        if (! $user?->isHq()) {
            return [];
        }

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

    private function currentUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    private function syncMaintenance(array $items): void
    {
        $ids = [];

        foreach ($items as $item) {
            $id = (int) $item['id'];
            $ids[] = $id;

            MaintenanceIssue::updateOrCreate(['id' => $id], [
                'branch_id' => $this->lookup->branchId($item['branch']),
                'category_id' => $this->lookup->categoryId($item['category'] ?? '', 'maintenance'),
                'title' => $item['title'],
                'priority' => $item['priority'] ?? 'Medium',
                'officer_id' => $this->lookup->officerId($item['officer'] ?? ''),
                'target_date' => $item['targetDate'] ?: null,
                'status' => $item['status'],
            ]);
        }

        $query = MaintenanceIssue::query();
        $ids === [] ? $query->delete() : $query->whereNotIn('id', $ids)->delete();
    }

    private function syncLicences(array $items): void
    {
        $ids = [];

        foreach ($items as $item) {
            $id = (int) $item['id'];
            $ids[] = $id;

            Licence::updateOrCreate(['id' => $id], [
                'branch_id' => $this->lookup->branchId($item['branch']),
                'category_id' => $this->lookup->categoryId($item['category'] ?? '', 'licences'),
                'title' => $item['title'],
                'authority' => $item['authority'] ?? '',
                'expiry_date' => $item['expiryDate'] ?: null,
                'status' => $item['status'],
            ]);
        }

        $query = Licence::query();
        $ids === [] ? $query->delete() : $query->whereNotIn('id', $ids)->delete();
    }

    private function syncRcsa(array $items): void
    {
        $user = $this->currentUser();
        $ids = [];

        foreach ($items as $item) {
            $id = (int) $item['id'];
            $ids[] = $id;

            if ($user?->isBranch()) {
                $row = RcsaAssessment::query()->find($id);
                if (! $row) {
                    continue;
                }

                $row->fill([
                    'status' => $item['status'],
                    'remarks' => $item['remarks'] ?? '',
                    'action_plan' => $item['actionPlan'] ?? '',
                    'target_date' => $item['targetDate'] ?: null,
                ])->save();

                continue;
            }

            RcsaAssessment::updateOrCreate(['id' => $id], [
                'branch_id' => $this->lookup->branchId($item['branch']),
                'rcsa_template_id' => $this->lookup->resolveRcsaTemplateId($item['category'], $item['item']),
                'status' => $item['status'],
                'remarks' => $item['remarks'] ?? '',
                'action_plan' => $item['actionPlan'] ?? '',
                'target_date' => $item['targetDate'] ?: null,
            ]);
        }

        if ($user?->isBranch()) {
            return;
        }

        $query = RcsaAssessment::query();
        $ids === [] ? $query->delete() : $query->whereNotIn('id', $ids)->delete();
    }
}
