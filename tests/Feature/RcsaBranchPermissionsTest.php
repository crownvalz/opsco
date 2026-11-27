<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\RcsaAssessment;
use App\Models\RcsaTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RcsaBranchPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Keep workspace/edit window open for RCSA mutations.
        Carbon::setTestNow(Carbon::create(2026, 11, 15, 12, 0, 0));
    }

    public function test_branch_user_cannot_change_category_or_control_item_on_update(): void
    {
        [$branchUser, $assessment, $template] = $this->seedApprovedAssessment();

        $response = $this->actingAs($branchUser)->putJson("/dashboard/records/rcsa/{$assessment->id}", [
            'branch' => $branchUser->branch->name,
            'category' => 'CHANGED CATEGORY',
            'item' => 'Changed control item text',
            'status' => 'NO',
            'remarks' => 'Follow up needed',
            'actionPlan' => 'Fix by month end',
            'targetDate' => '2026-11-30',
        ]);

        $response->assertOk()
            ->assertJsonPath('record.status', 'NO')
            ->assertJsonPath('record.remarks', 'Follow up needed')
            ->assertJsonPath('record.actionPlan', 'Fix by month end')
            ->assertJsonPath('record.category', $template->category->name)
            ->assertJsonPath('record.item', $template->item)
            ->assertJsonPath('record.canEditStructure', false)
            ->assertJsonPath('record.canDelete', false);

        $this->assertDatabaseHas('rcsa_templates', [
            'id' => $template->id,
            'item' => $template->item,
        ]);
    }

    public function test_branch_user_cannot_delete_rcsa_item(): void
    {
        [$branchUser, $assessment] = $this->seedApprovedAssessment();

        $this->actingAs($branchUser)
            ->deleteJson("/dashboard/records/rcsa/{$assessment->id}")
            ->assertForbidden()
            ->assertJsonPath('message', 'Only Head Office Admin can delete RCSA items.');

        $this->assertDatabaseHas('rcsa_assessments', ['id' => $assessment->id]);
    }

    public function test_branch_new_item_requires_hq_approval(): void
    {
        [$branchUser] = $this->seedApprovedAssessment();

        $response = $this->actingAs($branchUser)->postJson('/dashboard/records/rcsa', [
            'branch' => $branchUser->branch->name,
            'category' => 'NEW BRANCH CATEGORY',
            'item' => 'Brand new control item from branch',
            'status' => 'N/E',
            'remarks' => '',
            'actionPlan' => '',
            'targetDate' => null,
        ]);

        $response->assertCreated()
            ->assertJsonPath('record.approvalStatus', 'pending')
            ->assertJsonPath('message', 'RCSA item submitted for Head Office approval.');

        $this->assertDatabaseHas('rcsa_templates', [
            'item' => 'Brand new control item from branch',
            'approval_status' => RcsaTemplate::APPROVAL_PENDING,
            'is_active' => false,
            'proposed_by_branch_id' => $branchUser->branch_id,
        ]);
    }

    public function test_hq_can_add_item_without_approval(): void
    {
        $branch = Branch::query()->create(['name' => 'Pemba Branch', 'is_active' => true]);
        $hq = User::factory()->hq()->create();

        $response = $this->actingAs($hq)->postJson('/dashboard/records/rcsa', [
            'branch' => $branch->name,
            'category' => 'HQ CATEGORY',
            'item' => 'HQ control item',
            'status' => 'YES',
            'remarks' => 'ok',
            'actionPlan' => '',
            'targetDate' => null,
        ]);

        $response->assertCreated()
            ->assertJsonPath('record.approvalStatus', 'approved')
            ->assertJsonPath('record.canEditStructure', true)
            ->assertJsonPath('record.canDelete', true);

        $this->assertDatabaseHas('rcsa_templates', [
            'item' => 'HQ control item',
            'approval_status' => RcsaTemplate::APPROVAL_APPROVED,
            'is_active' => true,
        ]);
    }

    public function test_hq_can_approve_pending_item_for_all_branches(): void
    {
        $branchA = Branch::query()->create(['name' => 'Pemba Branch', 'is_active' => true]);
        $branchB = Branch::query()->create(['name' => 'Main Branch Dar', 'is_active' => true]);
        $branchUser = User::factory()->branch($branchA->id)->create();
        $hq = User::factory()->hq()->create();

        $create = $this->actingAs($branchUser)->postJson('/dashboard/records/rcsa', [
            'branch' => $branchA->name,
            'category' => 'APPROVAL CAT',
            'item' => 'Needs HQ approval',
            'status' => 'N/E',
        ])->assertCreated();

        $templateId = (int) $create->json('record.templateId');

        $this->actingAs($hq)
            ->postJson("/rcsa/item-approvals/{$templateId}/approve")
            ->assertOk()
            ->assertJsonPath('message', 'RCSA item approved and rolled out to all active branches.');

        $this->assertDatabaseHas('rcsa_templates', [
            'id' => $templateId,
            'approval_status' => RcsaTemplate::APPROVAL_APPROVED,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('rcsa_assessments', [
            'branch_id' => $branchA->id,
            'rcsa_template_id' => $templateId,
        ]);
        $this->assertDatabaseHas('rcsa_assessments', [
            'branch_id' => $branchB->id,
            'rcsa_template_id' => $templateId,
        ]);
    }

    /**
     * @return array{0: User, 1: RcsaAssessment, 2: RcsaTemplate}
     */
    private function seedApprovedAssessment(): array
    {
        $branch = Branch::query()->create(['name' => 'Pemba Branch', 'is_active' => true]);
        $user = User::factory()->branch($branch->id)->create();

        $category = Category::query()->create([
            'module' => 'rcsa',
            'name' => 'COMPLIANCE ISSUES',
            'is_active' => true,
        ]);

        $template = RcsaTemplate::query()->create([
            'category_id' => $category->id,
            'item' => 'Fire certificate',
            'sort_order' => 1,
            'is_active' => true,
            'approval_status' => RcsaTemplate::APPROVAL_APPROVED,
        ]);

        $assessment = RcsaAssessment::query()->create([
            'branch_id' => $branch->id,
            'rcsa_template_id' => $template->id,
            'status' => 'N/E',
            'remarks' => null,
            'action_plan' => null,
            'target_date' => null,
        ]);

        $user->setRelation('branch', $branch);

        return [$user, $assessment, $template->load('category')];
    }
}
