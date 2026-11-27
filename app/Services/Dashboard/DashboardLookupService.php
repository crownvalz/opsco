<?php

namespace App\Services\Dashboard;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Officer;
use App\Models\RcsaTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DashboardLookupService
{
    public function branchId(string $name): int
    {
        return Branch::firstOrCreate(
            ['name' => trim($name)],
            ['is_active' => true]
        )->id;
    }

    public function categoryId(string $name, string $module): ?int
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        return Category::firstOrCreate(
            ['module' => $module, 'name' => $name],
            ['is_active' => true]
        )->id;
    }

    public function officerId(string $name): ?int
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        return Officer::firstOrCreate(
            ['name' => $name],
            ['is_active' => true]
        )->id;
    }

    /**
     * @param  array{requiresApproval?: bool, user?: ?User, branchId?: ?int}  $options
     */
    public function resolveRcsaTemplateId(string $category, string $item, array $options = []): int
    {
        $categoryId = $this->categoryId($category, 'rcsa');
        $item = trim($item);

        $template = RcsaTemplate::query()
            ->where('category_id', $categoryId)
            ->where('item', $item)
            ->where('approval_status', '!=', RcsaTemplate::APPROVAL_REJECTED)
            ->orderByRaw("CASE approval_status WHEN 'approved' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END")
            ->first();

        if ($template) {
            return $template->id;
        }

        $requiresApproval = (bool) ($options['requiresApproval'] ?? false);
        /** @var User|null $user */
        $user = $options['user'] ?? null;

        return (int) DB::table('rcsa_templates')->insertGetId([
            'category_id' => $categoryId,
            'item' => $item,
            'sort_order' => 999999,
            'is_active' => ! $requiresApproval,
            'approval_status' => $requiresApproval
                ? RcsaTemplate::APPROVAL_PENDING
                : RcsaTemplate::APPROVAL_APPROVED,
            'proposed_by_user_id' => $requiresApproval ? $user?->id : null,
            'proposed_by_branch_id' => $requiresApproval
                ? ($options['branchId'] ?? $user?->branch_id)
                : null,
            'reviewed_by_user_id' => null,
            'reviewed_at' => null,
            'review_notes' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
