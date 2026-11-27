<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\MaintenanceIssue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_user_only_sees_own_branch_maintenance_in_state(): void
    {
        [$branchA, $branchB] = $this->seedBranches();
        $branchUser = User::factory()->branch($branchA->id)->create();

        MaintenanceIssue::query()->create([
            'branch_id' => $branchA->id,
            'category_id' => $this->maintenanceCategory()->id,
            'title' => 'Own branch issue',
            'priority' => 'High',
            'status' => 'Open',
        ]);
        MaintenanceIssue::query()->create([
            'branch_id' => $branchB->id,
            'category_id' => $this->maintenanceCategory()->id,
            'title' => 'Other branch issue',
            'priority' => 'Medium',
            'status' => 'Open',
        ]);

        $response = $this->actingAs($branchUser)->getJson('/state');

        $response->assertOk();
        $titles = collect($response->json('state.maintenance'))->pluck('title');
        $this->assertTrue($titles->contains('Own branch issue'));
        $this->assertFalse($titles->contains('Other branch issue'));
        $this->assertSame([], $response->json('pendingIssuesByBranch'));
    }

    public function test_director_sees_pending_issues_grouped_by_branch(): void
    {
        [$branchA, $branchB] = $this->seedBranches();
        $director = User::factory()->director()->create();

        MaintenanceIssue::query()->create([
            'branch_id' => $branchA->id,
            'category_id' => $this->maintenanceCategory()->id,
            'title' => 'Pemba open',
            'priority' => 'High',
            'status' => 'Open',
        ]);
        MaintenanceIssue::query()->create([
            'branch_id' => $branchB->id,
            'category_id' => $this->maintenanceCategory()->id,
            'title' => 'Dar in progress',
            'priority' => 'Medium',
            'status' => 'In Progress',
        ]);
        MaintenanceIssue::query()->create([
            'branch_id' => $branchB->id,
            'category_id' => $this->maintenanceCategory()->id,
            'title' => 'Dar resolved',
            'priority' => 'Low',
            'status' => 'Resolved',
        ]);

        $response = $this->actingAs($director)->getJson('/state');

        $response->assertOk();
        $groups = collect($response->json('pendingIssuesByBranch'));
        $this->assertCount(2, $groups);
        $pemba = $groups->firstWhere('branch', $branchA->name);
        $dar = $groups->firstWhere('branch', $branchB->name);
        $this->assertSame(1, $pemba['open']);
        $this->assertSame(1, $dar['inProgress']);
        $this->assertSame(1, $dar['total']);
    }

    public function test_branch_cannot_update_another_branch_issue(): void
    {
        [$branchA, $branchB] = $this->seedBranches();
        $branchUser = User::factory()->branch($branchA->id)->create();
        $foreign = MaintenanceIssue::query()->create([
            'branch_id' => $branchB->id,
            'category_id' => $this->maintenanceCategory()->id,
            'title' => 'Foreign issue',
            'priority' => 'High',
            'status' => 'Open',
        ]);

        $this->actingAs($branchUser)
            ->patchJson("/dashboard/records/maintenance/{$foreign->id}/status", [
                'status' => 'Resolved',
            ])
            ->assertForbidden()
            ->assertJsonPath('message', 'You can only manage records for your own branch.');
    }

    public function test_director_cannot_reset_dataset_but_hq_can(): void
    {
        $director = User::factory()->director()->create();
        $hq = User::factory()->hq()->create();

        $this->actingAs($director)
            ->postJson('/dashboard/reset')
            ->assertForbidden();

        // Reset may succeed or fail depending on seeder assets; assert role gate only.
        $response = $this->actingAs($hq)->postJson('/dashboard/reset');
        $this->assertNotSame(403, $response->status());
    }

    public function test_director_auth_payload_has_oversight_without_admin(): void
    {
        $director = User::factory()->director()->create([
            'name' => 'Director of Operations',
        ]);

        $auth = $director->toDashboardAuth();

        $this->assertTrue($auth['canOversee']);
        $this->assertTrue($auth['isDirector']);
        $this->assertFalse($auth['isAdmin']);
        $this->assertFalse($auth['isHq']);
        $this->assertSame('HQ', $auth['session']);
        $this->assertSame('Director of Operations', $auth['roleLabel']);
    }

    /**
     * @return array{0: Branch, 1: Branch}
     */
    private function seedBranches(): array
    {
        return [
            Branch::query()->create(['name' => 'Pemba Branch', 'is_active' => true]),
            Branch::query()->create(['name' => 'Main Branch Dar', 'is_active' => true]),
        ];
    }

    private function maintenanceCategory(): Category
    {
        return Category::query()->firstOrCreate(
            ['module' => 'maintenance', 'name' => 'Facilities'],
            ['is_active' => true]
        );
    }
}
