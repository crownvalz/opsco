<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Category;
use App\Models\DashboardOption;
use App\Models\Licence;
use App\Models\MaintenanceIssue;
use App\Models\Officer;
use App\Models\RcsaAssessment;
use App\Models\RcsaTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MonoDashboardSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    private array $sampleBranches = [
        'Pemba Branch',
        'Sabasaba Service Center',
        'Main Branch Dar',
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $questions = $this->json('rcsa_templates.json');
            $maintenance = $this->json('maintenance.json');
            $licences = $this->json('licences.json');

            foreach ($this->sampleBranches as $name) {
                Branch::query()->updateOrCreate(
                    ['name' => $name],
                    ['is_active' => true],
                );
            }

            Branch::query()
                ->whereNotIn('name', $this->sampleBranches)
                ->update(['is_active' => false]);

            $maintenanceCategories = array_unique(array_column($maintenance, 'category'));
            $licenceCategories = array_unique(array_column($licences, 'category'));
            $rcsaCategories = array_unique(array_column($questions, 'category'));

            foreach ($maintenanceCategories as $name) {
                Category::query()->firstOrCreate(
                    ['module' => 'maintenance', 'name' => $name],
                    ['is_active' => true],
                );
            }
            foreach ($licenceCategories as $name) {
                Category::query()->firstOrCreate(
                    ['module' => 'licences', 'name' => $name],
                    ['is_active' => true],
                );
            }

            foreach ([
                'Security Manager',
                'Operations Control Manager',
                'Legal Manager',
                'SMRB',
            ] as $name) {
                Officer::query()->firstOrCreate(
                    ['name' => $name],
                    ['is_active' => true],
                );
            }

            foreach ([
                'status' => ['Open', 'In Progress', 'Resolved', 'Valid', 'Renewal Pending', 'Expired', 'YES', 'NO', 'N/A', 'N/E'],
                'priority' => ['High', 'Medium', 'Low'],
            ] as $group => $values) {
                foreach ($values as $index => $value) {
                    DashboardOption::query()->firstOrCreate(
                        ['group_key' => $group, 'option_value' => $value],
                        ['label' => $value, 'sort_order' => $index + 1, 'is_active' => true],
                    );
                }
            }

            foreach ($maintenance as $row) {
                $branch = Branch::query()->firstOrCreate(['name' => $row['branch']], ['is_active' => true]);
                $category = Category::query()->firstOrCreate(
                    ['module' => 'maintenance', 'name' => $row['category']],
                    ['is_active' => true],
                );
                $officer = Officer::query()->firstOrCreate(
                    ['name' => $row['officer']],
                    ['is_active' => true],
                );

                MaintenanceIssue::query()->updateOrCreate(['id' => $row['id']], [
                    'branch_id' => $branch->id,
                    'category_id' => $category->id,
                    'title' => $row['title'],
                    'priority' => $row['priority'],
                    'officer_id' => $officer->id,
                    'target_date' => $row['targetDate'] ?: null,
                    'status' => $row['status'],
                ]);
            }

            foreach ($licences as $row) {
                $branch = Branch::query()->firstOrCreate(['name' => $row['branch']], ['is_active' => true]);
                $category = Category::query()->firstOrCreate(
                    ['module' => 'licences', 'name' => $row['category']],
                    ['is_active' => true],
                );

                Licence::query()->updateOrCreate(['id' => $row['id']], [
                    'branch_id' => $branch->id,
                    'category_id' => $category->id,
                    'title' => $row['title'],
                    'authority' => $row['authority'],
                    'expiry_date' => $row['expiryDate'] ?: null,
                    'status' => $row['status'],
                ]);
            }

            // Replace master RCSA checklist so every branch uses the Pemba Excel preset.
            RcsaAssessment::query()->delete();
            RcsaTemplate::query()->delete();
            Category::query()->where('module', 'rcsa')->delete();

            foreach ($rcsaCategories as $name) {
                Category::query()->create([
                    'module' => 'rcsa',
                    'name' => $name,
                    'is_active' => true,
                ]);
            }

            foreach ($questions as $index => $question) {
                $category = Category::query()->firstOrCreate(
                    ['module' => 'rcsa', 'name' => $question['category']],
                    ['is_active' => true],
                );

                RcsaTemplate::query()->create([
                    'category_id' => $category->id,
                    'item' => $question['item'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ]);
            }

            $templates = RcsaTemplate::query()->where('is_active', true)->orderBy('sort_order')->get();
            foreach ($this->sampleBranches as $branchName) {
                $branch = Branch::query()->where('name', $branchName)->firstOrFail();
                foreach ($templates as $template) {
                    RcsaAssessment::query()->firstOrCreate(
                        [
                            'branch_id' => $branch->id,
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
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function json(string $filename): array
    {
        $path = database_path('seeders/data/'.$filename);
        if (! is_file($path)) {
            throw new \RuntimeException("Missing seed data: {$path}");
        }

        return json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }
}
