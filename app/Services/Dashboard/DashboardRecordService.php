<?php

namespace App\Services\Dashboard;

use App\Models\Licence;
use App\Models\MaintenanceIssue;
use App\Models\RcsaAssessment;
use App\Models\RcsaTemplate;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DashboardRecordService
{
    public function __construct(
        private readonly DashboardLookupService $lookup,
        private readonly DashboardStateService $state,
    ) {}

    public function create(string $module, array $payload): array
    {
        return DB::transaction(function () use ($module, $payload) {
            $record = match ($module) {
                'maintenance' => $this->createMaintenance($payload),
                'licences' => $this->createLicence($payload),
                'rcsa' => $this->createRcsa($payload),
                default => throw new InvalidArgumentException('Unknown module.'),
            };

            return $this->findMapped($module, $record->id);
        });
    }

    public function update(string $module, int $id, array $payload): array
    {
        return DB::transaction(function () use ($module, $id, $payload) {
            match ($module) {
                'maintenance' => $this->updateMaintenance($id, $payload),
                'licences' => $this->updateLicence($id, $payload),
                'rcsa' => $this->updateRcsa($id, $payload),
                default => throw new InvalidArgumentException('Unknown module.'),
            };

            return $this->findMapped($module, $id);
        });
    }

    public function updateStatus(string $module, int $id, string $status): array
    {
        return DB::transaction(function () use ($module, $id, $status) {
            $model = $this->model($module)::query()->findOrFail($id);
            $this->assertBranchOwnsRecord($model);

            $model->status = $status;
            $model->save();

            return $this->findMapped($module, $id);
        });
    }

    public function delete(string $module, int $id): void
    {
        $user = $this->currentUser();
        if ($module === 'rcsa' && $user && ! $user->isHeadOfficeAdmin()) {
            throw new InvalidArgumentException('Only Head Office Admin can delete RCSA items.');
        }

        $model = $this->model($module)::query()->findOrFail($id);
        $this->assertBranchOwnsRecord($model);
        $model->delete();
    }

    private function createMaintenance(array $payload): MaintenanceIssue
    {
        return MaintenanceIssue::create([
            'branch_id' => $this->lookup->branchId($payload['branch']),
            'category_id' => $this->lookup->categoryId($payload['category'] ?? '', 'maintenance'),
            'title' => $payload['title'],
            'priority' => $payload['priority'] ?? 'Medium',
            'officer_id' => $this->lookup->officerId($payload['officer'] ?? ''),
            'target_date' => $payload['targetDate'] ?: null,
            'status' => $payload['status'] ?? 'Open',
        ]);
    }

    private function updateMaintenance(int $id, array $payload): void
    {
        $row = MaintenanceIssue::query()->findOrFail($id);
        $this->assertBranchOwnsRecord($row);
        $row->fill([
            'branch_id' => $this->lookup->branchId($payload['branch']),
            'category_id' => $this->lookup->categoryId($payload['category'] ?? '', 'maintenance'),
            'title' => $payload['title'],
            'priority' => $payload['priority'] ?? 'Medium',
            'officer_id' => $this->lookup->officerId($payload['officer'] ?? ''),
            'target_date' => $payload['targetDate'] ?: null,
            'status' => $payload['status'] ?? 'Open',
        ])->save();
    }

    private function createLicence(array $payload): Licence
    {
        return Licence::create([
            'branch_id' => $this->lookup->branchId($payload['branch']),
            'category_id' => $this->lookup->categoryId($payload['category'] ?? '', 'licences'),
            'title' => $payload['title'],
            'authority' => $payload['authority'] ?? '',
            'expiry_date' => $payload['expiryDate'] ?: null,
            'status' => $payload['status'] ?? 'Valid',
        ]);
    }

    private function updateLicence(int $id, array $payload): void
    {
        $row = Licence::query()->findOrFail($id);
        $this->assertBranchOwnsRecord($row);
        $row->fill([
            'branch_id' => $this->lookup->branchId($payload['branch']),
            'category_id' => $this->lookup->categoryId($payload['category'] ?? '', 'licences'),
            'title' => $payload['title'],
            'authority' => $payload['authority'] ?? '',
            'expiry_date' => $payload['expiryDate'] ?: null,
            'status' => $payload['status'] ?? 'Valid',
        ])->save();
    }

    private function createRcsa(array $payload): RcsaAssessment
    {
        $user = $this->currentUser();
        $branchId = $this->lookup->branchId($payload['branch']);
        $item = trim((string) ($payload['item'] ?? $payload['title'] ?? ''));
        $category = trim((string) ($payload['category'] ?? ''));

        $existing = RcsaTemplate::query()
            ->whereHas('category', fn ($query) => $query->where('module', 'rcsa')->where('name', $category))
            ->where('item', $item)
            ->where('approval_status', RcsaTemplate::APPROVAL_APPROVED)
            ->first();

        $requiresApproval = $user?->isBranch() && ! $existing;

        $templateId = $this->lookup->resolveRcsaTemplateId($category, $item, [
            'requiresApproval' => $requiresApproval,
            'user' => $user,
            'branchId' => $branchId,
        ]);

        return RcsaAssessment::query()->firstOrCreate(
            [
                'branch_id' => $branchId,
                'rcsa_template_id' => $templateId,
            ],
            [
                'status' => $payload['status'] ?? 'N/E',
                'remarks' => $payload['remarks'] ?? '',
                'action_plan' => $payload['actionPlan'] ?? '',
                'target_date' => ($payload['targetDate'] ?? null) ?: null,
            ],
        );
    }

    private function updateRcsa(int $id, array $payload): void
    {
        $row = RcsaAssessment::query()->with('template')->findOrFail($id);
        $this->assertBranchOwnsRecord($row);
        $user = $this->currentUser();

        if ($user?->isBranch() || $user?->isDirector()) {
            $row->fill([
                'status' => $payload['status'] ?? $row->status,
                'remarks' => $payload['remarks'] ?? $row->remarks,
                'action_plan' => $payload['actionPlan'] ?? $row->action_plan,
                'target_date' => array_key_exists('targetDate', $payload)
                    ? ($payload['targetDate'] ?: null)
                    : $row->target_date,
            ])->save();

            return;
        }

        $row->fill([
            'branch_id' => $this->lookup->branchId($payload['branch']),
            'rcsa_template_id' => $this->lookup->resolveRcsaTemplateId(
                $payload['category'],
                $payload['item'] ?? $payload['title'] ?? ''
            ),
            'status' => $payload['status'] ?? 'N/E',
            'remarks' => $payload['remarks'] ?? '',
            'action_plan' => $payload['actionPlan'] ?? '',
            'target_date' => $payload['targetDate'] ?: null,
        ])->save();
    }

    private function assertBranchOwnsRecord(object $model): void
    {
        $user = $this->currentUser();
        if (! $user?->isBranch()) {
            return;
        }

        if (! $user->branch_id) {
            throw new InvalidArgumentException('Your account is not linked to a branch.');
        }

        if (! isset($model->branch_id) || (int) $model->branch_id !== (int) $user->branch_id) {
            throw new InvalidArgumentException('You can only manage records for your own branch.');
        }
    }

    private function findMapped(string $module, int $id): array
    {
        $state = $this->state->state();
        $row = collect($state[$module])->firstWhere('id', $id);

        if (! $row) {
            throw new InvalidArgumentException('Record not found after save.');
        }

        return $row;
    }

    private function model(string $module): string
    {
        return match ($module) {
            'maintenance' => MaintenanceIssue::class,
            'licences' => Licence::class,
            'rcsa' => RcsaAssessment::class,
            default => throw new InvalidArgumentException('Unknown module.'),
        };
    }

    private function currentUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
